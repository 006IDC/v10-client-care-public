<?php
namespace app\common\logic {
    final class EmailLogic
    {
        public static $messages = [];
        public static $fail = false;

        public function sendBase(array $message): array
        {
            self::$messages[] = $message;
            if (self::$fail) {
                throw new \RuntimeException('Synthetic uncertain response');
            }
            return ['status' => 200, 'data' => $message];
        }
    }
}
namespace app\admin\model {
    final class AuthRuleModel
    {
        public static $permissions=[];
        public function getAdminAuthRule($adminId): array { return self::$permissions[$adminId]??[]; }
    }
    final class EmailLogModel
    {
        public static $rows = [];

        public function createEmailLog(array $row): void
        {
            self::$rows[] = $row;
        }
    }
}
namespace {
    use addon\six_client_care\service\Engine;
    use addon\six_client_care\service\Catalog;
    use addon\six_client_care\service\Rules;
    use app\admin\model\EmailLogModel;
    use app\common\logic\EmailLogic;
    use think\facade\Db;

    require __DIR__.'/support/MemoryDb.php';
    foreach (['Authorization','Audience','Rules','Content','Schedule','Catalog','Engine','NativeNotice'] as $class) {
        require __DIR__.'/../six_client_care/service/'.$class.'.php';
    }

    $currentAdmin = 1;
    $live = null;
    $veto = false;
    function get_admin_id() { return $GLOBALS['currentAdmin']; }
    function configuration($key) { return ['website_name'=>'Example','website_url'=>'https://example.invalid'][$key] ?? ''; }
    function config($key) { return $key === 'six_client_care.live_delivery' ? $GLOBALS['live'] : null; }
    function client_notice($params) { return $params['client_id'] === 101; }
    function hook($name, $params) { return $name === 'before_email_send' ? [['send' => !$GLOBALS['veto']]] : []; }
    function add_task($payload) { return ['status' => 200]; }
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
        echo 'PASS '.$message.PHP_EOL;
    }

    Db::$pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    Db::$pdo->exec(<<<'SQL'
        CREATE TABLE admin (id INTEGER, status INTEGER);
        INSERT INTO admin VALUES (1,1),(2,1);
        CREATE TABLE plugin (name TEXT,module TEXT,status INTEGER);
        INSERT INTO plugin VALUES ('SixClientCare','addon',1),('ExampleMail','mail',1);
        CREATE TABLE addon_six_client_care_setting (id INTEGER PRIMARY KEY,live_delivery INTEGER,updated_at INTEGER);
        INSERT INTO addon_six_client_care_setting VALUES (1,0,0);
        CREATE TABLE client (id INTEGER,username TEXT,status INTEGER,company TEXT,email TEXT,receive_email INTEGER,create_time INTEGER,last_login_time INTEGER);
        INSERT INTO client VALUES (101,'Ada',1,'Example','ada@example.invalid',1,1,1),(102,'Sam',1,'Example','sam@example.invalid',1,1,1);
        CREATE TABLE addon_six_client_care_rule (id INTEGER PRIMARY KEY, title TEXT, channel TEXT, body TEXT,
            granularity TEXT, interface_name TEXT, authorization TEXT, filters TEXT, schedule TEXT, status TEXT, version INTEGER,
            next_run_at INTEGER, last_error TEXT, created_at INTEGER, updated_at INTEGER, deleted_at INTEGER DEFAULT 0);
        CREATE TABLE addon_six_client_care_run (id INTEGER PRIMARY KEY, rule_id INTEGER, scheduled_at INTEGER, rule_version INTEGER,
            snapshot TEXT, status TEXT, cursor_id INTEGER DEFAULT 0, cutoff_id INTEGER, created_at INTEGER, finished_at INTEGER DEFAULT 0,
            reason TEXT, UNIQUE(rule_id,scheduled_at));
        CREATE TABLE addon_six_client_care_delivery (id INTEGER PRIMARY KEY, run_id INTEGER, rule_id INTEGER, client_id INTEGER,
            host_id INTEGER DEFAULT 0, username TEXT, contact TEXT, title TEXT, body TEXT, template_vars TEXT, status TEXT, reason TEXT,
            attempt INTEGER DEFAULT 0, queued_at INTEGER DEFAULT 0, lease_until INTEGER DEFAULT 0, created_at INTEGER, finished_at INTEGER DEFAULT 0,
            UNIQUE(run_id,client_id,host_id));
        CREATE TABLE addon_six_client_care_message (id INTEGER PRIMARY KEY, delivery_id INTEGER UNIQUE,
            client_id INTEGER, title TEXT, body TEXT, created_at INTEGER);
        SQL);

    $engine = new class extends Engine {
        public function settleAttempt(int $id,int $attempt,string $status): void
        {
            $this->state($id,$status,'stale worker',$attempt);
        }
        public function lateOccurrence(int $ruleId, int $seconds): string
        {
            $now=time();
            Db::name('addon_six_client_care_rule')->where('id',$ruleId)->update(['next_run_at'=>$now-$seconds]);
            $this->start($ruleId,$now);
            return (string)Db::name('addon_six_client_care_run')->where('rule_id',$ruleId)->value('status');
        }
        public function createOccurrence(int $ruleId): int
        {
            $now = time();
            Db::name('addon_six_client_care_rule')->where('id', $ruleId)->update(['next_run_at' => $now]);
            $this->start($ruleId, $now);
            $run = Db::name('addon_six_client_care_run')->where('rule_id', $ruleId)->find();
            $this->build((int) $run['id']);
            $this->build((int) $run['id']);
            return (int) Db::name('addon_six_client_care_delivery')->where('rule_id', $ruleId)->value('id');
        }
    };
    $inbox = [
        'title' => 'Hello @var(client_username)', 'body' => '<p>Hello @var(client_username)</p>', 'channel' => 'inbox',
        'granularity' => 'client', 'filters' => ['client_ids' => [101]],
        'schedule' => ['kind' => 'daily','start_date' => date('Y-m-d'),'time' => '09:00','timezone' => 'UTC'],
    ];
    $email = array_replace($inbox, ['channel' => 'email', 'interface_name' => 'ExampleMail']);
    $preview = Rules::preview($inbox);
    check($preview['total_clients'] === 1 && $preview['preview']['title'] === 'Hello Ada', 'exact customer filtering and preview');
    $draft = Rules::save($inbox);
    check($draft['status'] === 'draft' && Db::name('addon_six_client_care_delivery')->count() === 0, 'draft creates no delivery');
    $currentAdmin = 2;
    try {
        Rules::save($inbox);
        throw new \RuntimeException('Restricted administrator authored a rule');
    } catch (\InvalidArgumentException $expected) {
        check(true, 'administrator without native management right cannot author a rule');
    }
    check(Rules::syntheticPreview($inbox)['title']==='Hello 测试客户',
        'synthetic template test renders without sending to customers');
    \app\admin\model\AuthRuleModel::$permissions[2]=['addon\\six_client_care\\controller\\AdminController::create'];
    check(Rules::preview($inbox)['total_clients']===1,'delegated native manager may preview and author a rule');
    $delegated=Rules::save($inbox);
    check((int)$delegated['authorization']['admin_id']===2,'delegated rule captures its native author');
    \app\admin\model\AuthRuleModel::$permissions[2]=[];
    try {
        \addon\six_client_care\service\Authorization::context($delegated);
        throw new \RuntimeException('Revoked native role did not stop rule');
    } catch (\InvalidArgumentException $expected) {
        check(true,'revoked native manager cannot keep a rule active');
    }
    $currentAdmin = 1;
    $queue = static function (array $payload) use ($engine): int {
        $rule = Rules::save($payload);
        Rules::change($rule['id'], $rule['version'], 'enabled');
        return $engine->createOccurrence($rule['id']);
    };
    $lateRule=Rules::save($inbox+['enable'=>true]);
    check($engine->lateOccurrence($lateRule['id'],180)==='building',
        'three-minute scheduler delay remains eligible inside the configured 60-minute window');
    $status = static function (int $id): string {
        return (string) Db::name('addon_six_client_care_delivery')->where('id', $id)->value('status');
    };
    $dryInbox = $queue($inbox);
    $dryEmail = $queue($email);
    $live = 'true';
    check(Catalog::liveDelivery()===false,'string configuration cannot silently enable database-controlled live mode');
    Catalog::setLiveDelivery(true);
    $engine->deliver($dryInbox, 0);
    $engine->deliver($dryEmail, 0);
    check($status($dryInbox) === 'simulated' && $status($dryEmail) === 'simulated' &&
        Db::name('addon_six_client_care_message')->count() === 0 && !EmailLogic::$messages,
        'new installation simulates both channels and never promotes a queued simulation');

    $liveInbox = $queue($inbox);
    $engine->deliver($liveInbox, 0);
    $engine->deliver($liveInbox, 0);
    check($status($liveInbox) === 'inbox' && Db::name('addon_six_client_care_message')->count() === 1,
        'enabled inbox creates exactly one message on repeated wake-up');
    $interruptedInbox = $queue($inbox);
    Db::name('addon_six_client_care_delivery')->where('id',$interruptedInbox)
        ->update(['status'=>'sending','lease_until'=>time()-1]);
    $engine->tick();
    check($status($interruptedInbox) === 'pending',
        'interrupted local inbox claim returns to pending instead of becoming unknown');
    $engine->deliver($interruptedInbox, 1);
    check($status($interruptedInbox) === 'inbox' && Db::name('addon_six_client_care_message')->count() === 2,
        'recovered inbox claim creates one message');
    Db::name('addon_six_client_care_delivery')->where('id',$interruptedInbox)
        ->update(['status'=>'sending','lease_until'=>time()-1]);
    $engine->tick();
    check($status($interruptedInbox) === 'inbox' && Db::name('addon_six_client_care_message')->count() === 2,
        'completed local inbox write is recognized after a lost state acknowledgement');
    $staleWorker = $queue($inbox);
    Db::name('addon_six_client_care_delivery')->where('id',$staleWorker)
        ->update(['status'=>'sending','attempt'=>1,'lease_until'=>time()+300]);
    $engine->settleAttempt($staleWorker,0,'cancelled');
    check($status($staleWorker) === 'sending',
        'stale worker cannot overwrite the new inbox attempt');
    $cancelledRun = $queue($inbox);
    $cancelledRunId = (int)Db::name('addon_six_client_care_delivery')->where('id',$cancelledRun)->value('run_id');
    Db::name('addon_six_client_care_run')->where('id',$cancelledRunId)->update(['status'=>'cancelled']);
    Db::name('addon_six_client_care_delivery')->where('id',$cancelledRun)
        ->update(['status'=>'sending','lease_until'=>time()-1]);
    $engine->tick();
    check($status($cancelledRun) === 'cancelled',
        'expired inbox claim from a cancelled run does not become orphan pending work');
    $expiredRun = $queue($inbox);
    $expiredRunId = (int)Db::name('addon_six_client_care_delivery')->where('id',$expiredRun)->value('run_id');
    Db::name('addon_six_client_care_run')->where('id',$expiredRunId)->update(['scheduled_at'=>time()-7200]);
    Db::name('addon_six_client_care_delivery')->where('id',$expiredRun)
        ->update(['status'=>'sending','lease_until'=>time()-1]);
    $engine->tick();
    check($status($expiredRun) === 'cancelled',
        'expired inbox run does not regain a pending delivery');
    $exhausted = $queue($inbox);
    Db::name('addon_six_client_care_delivery')->where('id',$exhausted)
        ->update(['status'=>'sending','attempt'=>3,'lease_until'=>time()-1]);
    $engine->tick();
    check($status($exhausted) === 'failed',
        'repeated interrupted inbox claims stop at the retry limit');
    $liveEmail = $queue($email);
    $engine->deliver($liveEmail, 0);
    $engine->deliver($liveEmail, 0);
    check($status($liveEmail) === 'accepted' && count(EmailLogic::$messages) === 1 &&
        EmailLogic::$messages[0]['email'] === 'ada@example.invalid' && count(EmailLogModel::$rows) === 1,
        'synthetic mail driver receives the intended frozen message exactly once');
    $interruptedEmail = $queue($email);
    Db::name('addon_six_client_care_delivery')->where('id',$interruptedEmail)
        ->update(['status'=>'sending','lease_until'=>time()-1]);
    $engine->tick();
    check($status($interruptedEmail) === 'unknown' && count(EmailLogic::$messages) === 1,
        'expired external email claim remains held for manual reconciliation');

    $veto = true;
    $blocked = $queue($email);
    $engine->deliver($blocked, 0);
    check($status($blocked) === 'skipped' && count(EmailLogic::$messages) === 1, 'native pre-send veto blocks email');
    $veto = false;
    EmailLogic::$fail = true;
    $uncertain = $queue($email);
    $engine->deliver($uncertain, 0);
    $engine->deliver($uncertain, 0);
    check($status($uncertain) === 'unknown' && count(EmailLogic::$messages) === 2, 'uncertain email is not sent again');
    $disabled = $queue($email);
    Catalog::setLiveDelivery(false);
    $engine->deliver($disabled, 0);
    check($status($disabled) === 'simulated' && count(EmailLogic::$messages) === 2, 'turning off live delivery stops queued live email');
}
