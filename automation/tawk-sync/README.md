# Ugolini → tawk 独立后台同步（macOS）

同步 ugolinigroup.com 的公开页面、商品目录、展示价格和媒体链接到既有的 Ugolini / Giulia 知识来源。
保留 tawk 免费套餐，不依赖 Codex 或 OpenAI API。运行数据存放在 Mac 的 Library 目录，网站内容始终从官网读取。

## 换电脑安装

1. 在新 Mac 安装 Google Chrome、Node.js（含 npm，20 或以上，建议 LTS）及 Python 3.9 或以上。
2. 克隆本仓库，双击本目录中的 **安装并开启自动同步.command**。也可以在仓库根目录执行：

   ```sh
   python3 automation/tawk-sync/install_background.py setup
   ```

3. 首次在弹出的专用 Chrome 窗口登录已有 tawk 账户。安装器会自动抓取官网、上传新批次、验证回答，并注册 Mac 后台任务。
4. 出现“后台任务已启用”后即可退出 Codex 和终端；普通 Chrome 窗口无须保持打开。

缺少依赖、登录失败或验证未通过时，安装器会说明原因并退出；处理后重新运行即可。
现有运行数据、专用登录和可回滚文档会保留。安装器支持 Apple Silicon 和 Intel Mac，自动查找本机 Node/npm。

**克隆仓库本身不会执行安装或开启后台任务**，仍需主动运行一次安装器并完成 tawk 登录。
换电脑后，在旧 Mac 终端运行下面的命令停用旧后台任务，避免两台电脑同时更新同一个知识库：

```sh
launchctl bootout "gui/$(id -u)/com.ugolini.tawk-sync"
```

上面只停用当前登录会话。要使旧 Mac 下次登录也不启动，可将
`~/Library/LaunchAgents/com.ugolini.tawk-sync.plist` 移出 LaunchAgents 目录留作备份。

## 日常运行

- 登录 Mac 时检查一次，此后每小时 25 分检查。需要联网和电脑唤醒；错过的日历任务在唤醒后合并执行一次。
- 没有内容变化时只抓取公开网站，不调用 tawk AI；有变化时才上传和校验回答。回答校验使用 tawk 已有 AI 额度。
- 更新失败时保留上次有效知识；新文件完成处理后才停用旧批次。意外退出后先恢复未完成的切换，再重试。
- 不自动发送提醒。登录失效时需手动恢复；tawk 界面改版、维护或额度不足也可能阻止更新。
- 不永久删除旧文档，不更改套餐、模型、WordPress 或 SureCart，不操作其他 property。

程序目录：`~/Library/Application Support/Ugolini Tawk Sync/`。
需要检查登录时，双击其中的 **登录或恢复同步.command**；出现登录页时重新登录，进入 Giulia 后自动关闭则代表登录有效。
**立即检查同步.command** 可手动发起检查。状态为 `status.json`，输出为 `worker.log`，错误为 `worker-error.log`。

启动项为 `~/Library/LaunchAgents/com.ugolini.tawk-sync.plist`。安装后代码和状态已复制到 Library，仓库移动不影响已安装任务。
更新程序：拉取仓库后再次运行安装器。自动运行内容仅覆盖 tawk 同步，不负责迁移/安装 WordPress 网站或其他聊天项目。

## 备份与限制

GitHub 只保存程序、锁定的依赖清单、测试和说明。专用 Chrome 登录状态、配置、日志、抓取快照、截图和同步收据都留在本机，不能提交。
新电脑通过官网和既有 tawk 后台重新建立状态，不需要旧电脑的快照或密码文件。其他人工添加的知识继续保留在 tawk 云端。

自动校验不能保证每个自然语言回答永远准确。旧文档保留以供恢复，存储会随更新增大。
同步公开网页文字、价格和媒体链接；二进制文件变化不会自动重新 OCR 或转录视频。

## 开发验证

```sh
python3 -m unittest discover -s automation/tawk-sync -p 'test_*.py'
node --test automation/tawk-sync/test_background.mjs
python3 automation/tawk-sync/sync.py self-test
```

使用 GitHub 克隆或 ZIP 的全新代码安装时，不应包含任何 `chrome-profile`、`outputs` 或本机状态文件。
