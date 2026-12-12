# V10 用户关怀插件

**当前预发行：** [v0.4.2](https://github.com/006IDC/v10-client-care-public/releases/tag/v0.4.2)。[安装与首次使用](docs/INSTALLATION.md) · [兼容范围](docs/COMPATIBILITY.md) · [变更](CHANGELOG.md)。

**[下载安装包 six_client_care-0.4.2.zip](https://github.com/006IDC/v10-client-care-public/releases/download/v0.4.2/six_client_care-0.4.2.zip)**　[本版改动与验证](docs/RELEASE-0.4.2.md)

请下载上方 ZIP，跳过 GitHub 自动生成的 Source code。解压后的插件目录为 `public/plugins/addon/six_client_care/`。启用原生定时调度与队列。首次安装默认模拟投递，确认名单和渠道后再切换实际投递。

支持指定10.7.5原包；官方默认 PC 主题同时提供响应式手机 H5。具体已验业务见兼容范围，10.4.6、独立 mobile 与第三方主题未验。同公开旧版走原生本地升级，不用卸载重装代替。


面向智简魔方 V10 的客户筛选、关怀规则和投递记录插件。系统管理员可以根据客户、注册时间、活跃度及持有商品筛选对象，预览名单和消息，再按一次性或周期计划发送。客户可在自己的「关怀消息」中查看、标记已读或删除站内信。

## 安装

1. 准备带原生任务调度和队列的 V10 站点，PHP 启用 DOM、mbstring 和 PDO MySQL。0.4.2 已在 V10 10.7.5 隔离站用最终 ZIP 验收；10.7.4、10.4.6 等其他版本尚未验证。
2. 将 `six_client_care/` 整个目录放入站点的 `public/plugins/addon/`，在原生后台应用列表安装并启用「用户关怀」。后台管理和客户收件箱由 V10 注册菜单。测试文件不属于插件目录。
3. 给管理员分配原生「用户关怀」权限后打开插件，新建规则、选择客户和渠道、先做合成样本测试与名单预览，再保存草稿或启用。邮件规则需要一个启用的原生邮件接口。查看「发送记录」可核对各批次和投递状态。

新安装默认模拟投递，记录显示「已模拟」，不会发邮件或站内信。管理员核对合成样本、指定客户名单和模拟记录后，可在后台切换为实际投递；模式存于插件设置表，无须改服务器配置。升级时若站点原有 `config/six_client_care.php` 的 `live_delivery` 为布尔 `true`，首次创建设置表会沿用该状态，管理员可在后台调整。模拟批次不会因切换自动实发；切回模拟时，尚未发送的实际批次按模拟处理。邮件「接口已受理」不等于送达，未知结果需核对服务商记录。

普通兼容升级保留已授权的规则和待投递任务；缺失授权的旧规则仍会暂停并等待管理员复核。卸载会暂停规则、取消待投递任务并保留专属表与历史，正在运行的投递会阻止卸载。避免与提供同名关怀功能的旧版或整合版同时安装。

## 本地测试

```sh
find six_client_care -name '*.php' -exec php -l {} \;
php tests/domain.php
php tests/delivery.php
php tests/uninstall_guard.php
node --test tests/inbox-return.test.cjs
```

PHP 行为用例使用合成记录、内存 SQLite 和模拟邮件驱动。前端测试以模拟请求执行 PC 和移动收件箱。隔离的原生 10.7.5 站已验安装与非 ID 1 管理员权限、模拟站内信规则和投递、迟到与过期窗口、普通升级保留待发任务、历史模拟批次不因切换而实发，以及撤权后停止投递。准确旧 0.3.0 ZIP 的原生 Engine 生成待发后，升级到 0.4.0 保留同一规则、批次、投递 ID、内容摘要与 pending 状态。真实 PC/窄屏浏览器中后台模式明确显示模拟，收件箱站内信打开自动已读和删除均已回读，无控制台错误；窄屏仍选用 PC 模板，原生 mobile 壳未提供。还已验旧发行包到本候选的原生升级、非空合成业务行保留、启停与卸载重装，历史只读工具在非空隔离库运行通过。全新专属库中唯一合成 inbox Wait 已由原包 `cron/task.php` 的原生 worker 领取：父任务 Finish、投递 inbox、站内信唯一、批次 done；原生清理 Finish 队列行后无剩余 Wait，验收脚本已恢复模拟并暂停合成规则。真实邮件/短信外发、生产队列并发、原生 mobile 模板及生产历史数据迁移仍未验。详见[整改记录](docs/remediation-20261210.md)。

源代码使用 MIT 许可证。宿主及其依赖见 [第三方声明](THIRD_PARTY_NOTICES.md)。

## 发行构建

使用本仓已提交源码运行 `python3 tools/build.py --output dist`，生成只含本插件目录的安装 ZIP、逐文件清单和 SHA256SUMS。构建不读取工作树未提交修改，不包含宿主、测试数据或 Git 历史。安装前核验摘要，再将插件目录放入宿主 `public/plugins/addon/`。

版本 0.3.0 的历史验证范围见 [VALIDATION.md](VALIDATION.md)。0.4.0 的既有证据见 [整改记录](docs/remediation-20261210.md)；0.4.1 手机页菜单依赖修复见 [变更记录](CHANGELOG.md)，默认主题响应式 H5 已实走列表、读信、已读与删除；独立 mobile 主题未验。
