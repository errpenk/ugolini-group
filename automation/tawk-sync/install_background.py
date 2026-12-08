"""Install on a Mac, sign in once, verify synchronization, then enable launchd."""
import argparse
import json
import os
import plistlib
import shlex
import shutil
import subprocess
import sys
from pathlib import Path

SOURCE = Path(__file__).resolve().parent
DEST = Path.home() / 'Library/Application Support/Ugolini Tawk Sync'
PLIST = Path.home() / 'Library/LaunchAgents/com.ugolini.tawk-sync.plist'
LABEL = 'com.ugolini.tawk-sync'


def prerequisites():
    if sys.platform != 'darwin' or sys.version_info < (3, 9):
        raise RuntimeError('需要 macOS 和 Python 3.9 或以上。https://www.python.org/downloads/macos/')
    if not Path('/Applications/Google Chrome.app').exists():
        raise RuntimeError('请先安装 Google Chrome：https://www.google.com/chrome/')
    node, npm = shutil.which('node'), shutil.which('npm')
    if not node or not npm:
        raise RuntimeError('请先安装 Node.js（含 npm）：https://nodejs.org/；然后重新运行安装器。')
    major = int(subprocess.check_output([node, '-p', 'process.versions.node.split(".")[0]'], text=True).strip())
    if major < 20:
        raise RuntimeError('Node.js 需要 20 或以上，建议安装当前 LTS 版本。')
    return node, npm


def install_files():
    node, npm = prerequisites()
    lock = DEST / 'worker.lock'
    if lock.exists():
        try:
            pid = int(lock.read_text())
            if pid > 1:
                os.kill(pid, 0)
                raise RuntimeError('同步正在运行，请等待本次完成后再安装。')
        except ProcessLookupError:
            pass
        except ValueError:
            raise RuntimeError('同步锁状态不完整，请检查 worker.lock 后重试。')
    DEST.mkdir(parents=True, exist_ok=True, mode=0o700)
    os.chmod(DEST, 0o700)
    for name in ('sync.py', 'background.mjs', 'package.json', 'package-lock.json'):
        shutil.copy2(SOURCE / name, DEST / name)
    wanted = json.loads((SOURCE / 'package.json').read_text())['dependencies']['playwright-core']
    installed = DEST / 'node_modules/playwright-core/package.json'
    if not installed.exists() or json.loads(installed.read_text())['version'] != wanted:
        subprocess.run([npm, 'ci', '--ignore-scripts', '--no-audit', '--no-fund'], cwd=DEST, check=True)
    (DEST / 'outputs/tawk-auto-sync/state').mkdir(parents=True, exist_ok=True, mode=0o700)
    config = DEST / 'config.json'
    config.write_text(json.dumps({'node': node, 'python': sys.executable}))
    config.chmod(0o600)
    shutil.copy2(SOURCE / 'README.md', DEST / '使用说明.txt')
    for name, mode in [('登录或恢复同步.command', '--login'), ('立即检查同步.command', '--run')]:
        command = DEST / name
        command.write_text('#!/bin/zsh\n' + shlex.join([node, str(DEST / 'background.mjs'), mode]) + '\n')
        command.chmod(0o700)
    print('同步程序已安装：' + str(DEST), flush=True)


def enable():
    verified = json.loads((DEST / 'verification.json').read_text())
    applied = json.loads((DEST / 'outputs/tawk-auto-sync/state/applied.json').read_text())
    if verified['batch'] != applied['batch'] or not (DEST / 'upload-verified.json').exists():
        raise RuntimeError('上传、数据来源和回答验证通过后，才能启用后台任务。')
    node = json.loads((DEST / 'config.json').read_text())['node']
    PLIST.parent.mkdir(parents=True, exist_ok=True)
    config = dict(Label=LABEL, ProgramArguments=[node, str(DEST / 'background.mjs'), '--run'],
                  WorkingDirectory=str(DEST), RunAtLoad=True, StartCalendarInterval={'Minute': 25},
                  ProcessType='Background', Umask=0o077,
                  StandardOutPath=str(DEST / 'worker.log'), StandardErrorPath=str(DEST / 'worker-error.log'),
                  EnvironmentVariables={'PATH': str(Path(node).parent) + ':/usr/bin:/bin', 'HOME': str(Path.home())})
    PLIST.write_bytes(plistlib.dumps(config))
    PLIST.chmod(0o600)
    domain = 'gui/' + str(os.getuid())
    subprocess.run(['launchctl', 'bootout', domain, str(PLIST)], capture_output=True)
    subprocess.run(['launchctl', 'bootstrap', domain, str(PLIST)], check=True)
    print('后台任务已启用：登录 Mac 时运行，此后每小时 25 分检查。Codex 可以退出。', flush=True)


def setup():
    install_files()
    config = json.loads((DEST / 'config.json').read_text())
    command = [config['node'], str(DEST / 'background.mjs')]
    if not (DEST / 'verification.json').exists():
        print('请在专用 Chrome 窗口登录 tawk；检测成功后安装器会继续。', flush=True)
        subprocess.run(command + ['--login'], check=True)
    subprocess.run(command + ['--run'], check=True)
    if not (DEST / 'verification.json').exists():
        subprocess.run(command + ['--verify'], check=True)
    if not (DEST / 'upload-verified.json').exists():
        subprocess.run(command + ['--probe'], check=True)
    enable()


if __name__ == '__main__':
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument('action', choices=['setup', 'install-files', 'enable'], nargs='?', default='setup')
    args = cli.parse_args()
    try:
        {'setup': setup, 'install-files': install_files, 'enable': enable}[args.action]()
    except (OSError, RuntimeError, subprocess.SubprocessError) as error:
        print('安装未完成：' + str(error), file=sys.stderr)
        sys.exit(1)
