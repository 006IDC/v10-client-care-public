# 用户关怀 v0.4.2（预发行）

[下载 six_client_care-0.4.2.zip](https://github.com/006IDC/v10-client-care-public/releases/download/v0.4.2/six_client_care-0.4.2.zip) · [安装说明](https://github.com/006IDC/v10-client-care-public/blob/v0.4.2/docs/INSTALLATION.md) · [兼容范围](https://github.com/006IDC/v10-client-care-public/blob/v0.4.2/docs/COMPATIBILITY.md)

站内信投递中断后先核对已保存消息，再按原投递时限和重试上限恢复。邮件结果不明时不自动重发。

## 安装与升级

下载上面的插件 ZIP，跳过 GitHub 自动生成的 Source code。将插件目录放在 `public/plugins/addon/six_client_care/`，在原生管理页安装并启用，按需分配权限。启用原生定时调度与队列。首次安装默认模拟投递，确认名单和渠道后再切换实际投递。

从 0.4.1 升级时，先备份原目录和数据库，再替换文件并执行原生本地升级。升级无需卸载。历史数据不会自动补发或重算。

## 本版验证

在 V10 10.7.5、PHP 7.4.34、MySQL 5.7.44 隔离环境完成安装、升级、启停、卸载重装和入口检查。检查已保存、可重试、外发未知、达到重试上限及超时 5 种中断情况。站内信恢复和人工重试共用 3 次重试额度。未外发真实邮件或短信。 其他宿主构建及第三方主题需单独验证。

SHA-256 `e95ec21d7cada205aa2f53b0afd199600bcbee179e592e19c9460a1c17f5af85`
