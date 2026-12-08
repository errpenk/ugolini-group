#!/bin/zsh
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"
cd -- "${0:A:h}" || exit 1
if command -v python3 >/dev/null 2>&1; then
  python3 install_background.py setup
  setup_result=$?
else
  print '请先安装 Python 3：https://www.python.org/downloads/macos/'
  setup_result=1
fi
if (( setup_result == 0 )); then
  print '\n安装完成。以后登录 Mac 并联网时自动运行。'
else
  print '\n安装未完成，请按上面的提示处理后重新运行。'
fi
read -k 1 '?按任意键关闭窗口…'
exit "$setup_result"
