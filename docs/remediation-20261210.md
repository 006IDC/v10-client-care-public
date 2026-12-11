# 0.4.0 本地候选整改

2026-12-10 至 11 日，仅候选源码与本地安装包；未发布、未接生产或真实通知。已验宿主仅 V10 10.7.5，10.7.4、10.4.6 等其他版本未验。

- 红：原 `Engine::start()` 在计划时间后 180 秒把仍在 60 分钟窗口内的批次标记 `missed`。现按规则的同一投递时限判定；`php tests/delivery.php` 的 180 秒对照通过。
- 普通升级只运行兼容建表和缺授权旧规则隔离，不再暂停所有已授权规则或取消待发批次。卸载仍按原保护流程暂停、排空及保留历史。
- 管理员可在后台查看和切换模拟/实际投递模式。新安装默认模拟；旧站第一次生成设置表时沿用原配置。批次保存模式快照，历史模拟批次不会自动变成实发。后台「合成样本测试」只渲染假客户/假商品，不入队、不发送。
- 权限由原生 `auth.php` 分级控制；规则保存及发送前复核创建管理员仍有效且有管理权限。`tests/delivery.php` 用合成角色证明授权、撤权与发送状态。
- 已通过 `tests/domain.php`、`tests/delivery.php`、`tests/uninstall_guard.php`、`node --test tests/inbox-return.test.cjs`。隔离原生站已验升级保留待发、角色菜单和真实 Db/Engine 的模拟站内信路径；旧发行包到本候选的准确 ZIP 原生升级、非空合成业务行保留、启停与卸载重装亦已验。真实 PC 与窄屏浏览器已核后台模式显示模拟、收件箱打开自动已读及删除并回读，无控制台错误；当前原生手机壳缺席，窄屏是 PC 模板响应式表现。MySQL 并发、真实邮件/短信、原生 mobile 模板及生产历史数据迁移仍未验。历史只读工具在非空隔离库运行通过。

## 升级前后只读核对

在具有原生配置和数据库只读权限的 V10 主机上，升级前后分别运行 `php tools/inspect-history.php /absolute/path/to/v10` 并保存 JSON。工具以只读事务统计五张专属表、规则与批次及投递的状态分组，并列出各组前 100 个内部 ID。`run_modes` 从创建批次时的快照区分模拟、实发与无法解析；`live_delivery_setting` 是当前后台模式。核对 `pending`、`building`、`ready`、`cancelled` 与 `simulated` 数量及 ID 的变化；升级不应自动把历史模拟批次改为实发。若规则标为 `missing_authorization`，须由管理员在后台重新核权后保存；不要直接修改表。报告不输出客户、消息、收件地址或凭据。

## 原生隔离站 HTTP 与引擎验收

`tests/native_http.php` 已在隔离 10.7.5、专属 MySQL 上完整运行 exit 0。通过原生后台 HTTP 建两组权限及两名非 ID 1 管理员（ID 3、4），三插件管理入口均验证有权通过、无权拒绝；创建的角色 ID 5、6。随后使用安装在该站的真实 native Db/Engine 和仅站内信、默认模拟的合成规则，180 秒迟到仍生成待发批次，4000 秒超出 60 分钟窗口标记 missed；普通 `upgrade()` 后待发仍在；把全局模式暂切实际时，旧模拟快照仍只成为 `simulated`，无站内信入库；撤销规则创建者管理权限后无投递。测试中的 late run ID 1、expired run ID 2、撤权 delivery ID 2，均已回读断言。此项不包含真实邮件/短信外发，也未验证生产队列并发；站点仍处于模拟模式。

脚本严格限定隔离根 `/dev/shm/006idc-public-v10-remediation-20261210/10.7.5`、`http://127.0.0.1:18995`、`v10_public_*` 与显式 `V10_TEST_DB_PORT`，需受控 `V10_TEST_ADMIN_JWT`、`V10_TEST_CLIENT_JWT`，以及本地合成通知接收端明确设置 `V10_TEST_SYNTHETIC_NOTICES=1`。原生建管理员会调用 `system_notice`，因此只可在合成接收端运行。脚本不输出令牌或随机密码。

## 0.3.0 旧包真实待发任务升级反例

`tests/native_old_pending_upgrade.php` 是独立两阶段验收工具，限本任务隔离根、`127.0.0.1:18995`、专属 `v10_public_lifecycle_single` 库和该任务的 `mysql.sock`。`seed` 阶段须在准确旧发行 ZIP `six_client_care-0.3.0.zip`（SHA256 `a1f8c4f0d5b9eaf8e47822e97ac68340f35e136e8051d60395ad9eb7833dcc32`）安装启用、模拟模式且合成客户 1 有效时运行；它核对旧版插件和 Engine 文件摘要，用原生管理员 API 建一条授权启用规则及一条草稿对照。随后只把本插件规则表的下一次执行时间调至当前前 30 秒，再通过**旧包自身** `Engine::start()` 和 `build()` 生成 `ready` 批次与 `pending` 投递。它不调用 `tick()`、`deliver()`，不入原生任务队列，不发通知。输出仅合成内部 ID、快照和内容摘要；待发标题、正文及客户资料不输出。

保存 `seed` 输出后，由生命周期主工具对准确旧包执行原生 `localUpgrade` 到 0.4.0 候选，再在同一隔离库运行 `verify`，将上次的 `rule_id`、`run_id`、`delivery_id`、`draft_id`、`snapshot_sha256`、`delivery_sha256` 分别映射到 `V10_TEST_CARE_RULE_ID`、`V10_TEST_CARE_RUN_ID`、`V10_TEST_CARE_DELIVERY_ID`、`V10_TEST_CARE_DRAFT_ID`、`V10_TEST_CARE_SNAPSHOT_SHA256`、`V10_TEST_CARE_DELIVERY_SHA256`。两阶段均需 `V10_TEST_BASE=http://127.0.0.1:18995`、`V10_TEST_DB_SOCKET=/dev/shm/006idc-public-v10-remediation-20261210/mysql.sock`、`V10_TEST_SYNTHETIC_NOTICES=1` 和隔离根位置参数；`seed` 额外需受控 `V10_TEST_ADMIN_JWT`。`verify` 只读，核授权规则与草稿、旧批次和待发投递的 ID/状态/摘要保持、模拟快照仍为假、站内信仍为零。原有生命周期草稿升级通过不等于此项通过；主 Agent 已在真实隔离旧包→新包流程执行并回读通过：同一旧规则、草稿、ready 批次和 pending 投递的 ID、内容摘要、状态均保留，历史模拟未转实发。

## 浏览器收件箱专用合成消息

`tests/native_inbox_ui_fixture.php` 仅在隔离 10.7.5 主数据库、HTTP `127.0.0.1:18995`、显式隔离数据库端口与合成通知接收端运行。使用受控 `V10_TEST_ADMIN_JWT`、`V10_TEST_BASE`、`V10_TEST_DB_PORT`、`V10_TEST_SYNTHETIC_NOTICES=1`；位置参数为同一隔离站根。运行前须原生关怀插件启用、后台模式为模拟、合成 client1 有效，且关怀表中没有其他 `pending`/`sending` 投递。工具经原生后台 API 创建仅针对 client1 的全新 inbox 规则，暂时切为实际模式，调用本插件 `Engine::start/build` 只生成该规则的批次，再用公开 `SixClientCare::taskRun` 精确投递这一条；不调用 `tick()` 或全局 `add_task`。它重复提交同一 `delivery_id`/`attempt` 核消息唯一，最后切回模拟并暂停合成规则。`taskRun` 没有额外 nonce；Engine 通过目标 ID、attempt、pending 状态、发送租约及规则创建者仍有原生管理权限来验证，站内信按 `delivery_id` 唯一入库。输出的合成 `message_id` 和标题供收件箱打开、自动标已读、删除和数据库回读。真实 PC 与窄屏浏览器已完成这些动作且无控制台错误；窄屏当前沿用 PC 壳，原生 mobile 模板尚未验。此脚本不证明邮件或生产通知通道。

## 全新隔离库的原生队列验收

10.7.5 的 `task` worker 读取全局 `task_wait` 待处理行，按 ID 升序每批最多 20 条；没有仅执行指定 ID 的原生命令参数。`task_client_care` worker 属于官方旧 `ClientCare` 插件，不处理本公开版。`tests/native_queue_fixture.php` 因此只允许全新的 `v10_public_lifecycle_care_*` 专属数据库，且运行前要求全部 `task_wait` 待处理行及关怀规则、批次、投递表均为空。使用前须由主验收端确认该库只有合成客户、关怀插件已启用、原生全局 worker 未启动、无会新增外部任务的 cron/应用请求。脚本不修改宿主源码，也不代替原生 worker 领取任务。

`setup` 阶段需受控环境变量 `V10_TEST_BASE=http://127.0.0.1:18995`、`V10_TEST_DB_PORT=18996`、`V10_TEST_SYNTHETIC_NOTICES=1`、`V10_TEST_ADMIN_JWT`，位置参数为专属隔离站根。它通过原生后台 API 新建仅 client1 的 inbox 规则，短暂开启实际模式，并只提前此规则的 `next_run_at`。调用真实 `Engine::tick()` 使其 `start/build/add_task`，随后严格断言全局可领的 Wait 只有这条 `addon_six_client_care_delivery`、payload 的 `delivery_id/attempt` 对齐、批次冻结的通道仅为 inbox、消息仍为零，输出唯一 `only_wait_id`。若数据库初始化自带任何 Wait，立即拒绝而不改动它。

主验收端在专属数据库运行了原包正式入口 `php ROOT/cron/task.php`：该文件加载原生 `config.php`、autoload 和 CLI runtime，调用 `$App->console->call('task')`；`config/console.php` 将 `task` 注册为 `app\command\Task`。唯一 Wait 1 已由原生 worker 领取，父 `task` 1 状态 Finish、投递 1 为 inbox、站内信 1 唯一、批次 1 为 done。原生 `Task::cleanTaskWait()` 会清理 Finish 的 `task_wait` 行，因此最终没有 Wait 行；先前断言要求保留 Finish 行与原生行为不符，修正版 `assert` 用 setup 收据中的 `V10_CARE_PARENT_TASK_ID`、`V10_CARE_DELIVERY_ID`、`V10_CARE_RUN_ID`、`V10_CARE_RULE_ID` 加位置参数 Wait ID 核对父任务类型、关联 ID、payload、授权、批次快照与唯一消息，兼容队列行已由原生清理。修正版 `assert` 已在同一专属库实际通过：`task_wait` 被原生清理、父任务 Finish、投递 inbox、站内信唯一、批次 done、Wait 0；随后经原生后台 API 恢复模拟模式并暂停合成规则。启动时曾误找缺失的 ROOT/think 等路径、旧断言曾误要求保留 Finish 队列行，均属于夹具入口/预期错误，不是运行插件故障；最后使用原包正式入口和准确清理合同完成。此轮未发邮件或短信，也未接共享或生产队列。
