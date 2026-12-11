<?php
namespace addon\six_client_care\service;
use think\facade\Db;
class Schema
{
    public static function install(): void
    {
        $prefix = (string) config('database.connections.mysql.prefix');
        if (!$prefix) $prefix = 'idcsmart_';
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $prefix)) throw new \RuntimeException('无效数据库表前缀');
        $tables = [
            'rule' => "id bigint unsigned NOT NULL AUTO_INCREMENT,title varchar(120) NOT NULL,channel varchar(12) NOT NULL,interface_name varchar(80) NOT NULL DEFAULT '',body mediumtext NOT NULL,granularity varchar(10) NOT NULL,filters text NOT NULL,schedule text NOT NULL,status varchar(12) NOT NULL DEFAULT 'draft',version int unsigned NOT NULL DEFAULT 1,next_run_at bigint NOT NULL DEFAULT 0,last_error varchar(500) NOT NULL DEFAULT '',created_at bigint NOT NULL,updated_at bigint NOT NULL,deleted_at bigint NOT NULL DEFAULT 0,PRIMARY KEY(id),KEY due(status,next_run_at)",
            'run' => "id bigint unsigned NOT NULL AUTO_INCREMENT,rule_id bigint unsigned NOT NULL,scheduled_at bigint NOT NULL,rule_version int unsigned NOT NULL,snapshot mediumtext NOT NULL,status varchar(12) NOT NULL DEFAULT 'building',cursor_id bigint NOT NULL DEFAULT 0,cutoff_id bigint NOT NULL DEFAULT 0,created_at bigint NOT NULL,finished_at bigint NOT NULL DEFAULT 0,reason varchar(500) NOT NULL DEFAULT '',PRIMARY KEY(id),UNIQUE KEY occurrence(rule_id,scheduled_at),KEY building(status,id)",
            'delivery' => "id bigint unsigned NOT NULL AUTO_INCREMENT,run_id bigint unsigned NOT NULL,rule_id bigint unsigned NOT NULL,client_id bigint unsigned NOT NULL,host_id bigint unsigned NOT NULL DEFAULT 0,username varchar(255) NOT NULL DEFAULT '',contact varchar(255) NOT NULL DEFAULT '',title varchar(255) NOT NULL,body mediumtext NOT NULL,template_vars text NOT NULL,status varchar(12) NOT NULL DEFAULT 'pending',reason varchar(500) NOT NULL DEFAULT '',attempt int NOT NULL DEFAULT 0,queued_at bigint NOT NULL DEFAULT 0,lease_until bigint NOT NULL DEFAULT 0,created_at bigint NOT NULL,finished_at bigint NOT NULL DEFAULT 0,PRIMARY KEY(id),UNIQUE KEY recipient(run_id,client_id,host_id),KEY dispatch(status,queued_at),KEY history(run_id,id)",
            'message' => "id bigint unsigned NOT NULL AUTO_INCREMENT,delivery_id bigint unsigned NOT NULL,client_id bigint unsigned NOT NULL,title varchar(255) NOT NULL,body mediumtext NOT NULL,created_at bigint NOT NULL,read_at bigint NOT NULL DEFAULT 0,deleted_at bigint NOT NULL DEFAULT 0,PRIMARY KEY(id),UNIQUE KEY delivery(delivery_id),KEY inbox(client_id,deleted_at,id)",
            'setting' => "id tinyint unsigned NOT NULL PRIMARY KEY,live_delivery tinyint(1) NOT NULL DEFAULT 0,updated_at bigint NOT NULL DEFAULT 0"
        ];
        foreach ($tables as $name => $ddl) Db::execute('CREATE TABLE IF NOT EXISTS `'.$prefix.'addon_six_client_care_'.$name.'` ('.$ddl.') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        Db::execute('INSERT IGNORE INTO `'.$prefix.'addon_six_client_care_setting` (`id`,`live_delivery`,`updated_at`) VALUES (1,'.(config('six_client_care.live_delivery') === true ? '1' : '0').','.time().')');
        // Both native install and upgrade use this path; never delete legacy history.
        $ruleTable=$prefix.'addon_six_client_care_rule';
        if(!Db::query('SHOW COLUMNS FROM `'.$ruleTable.'` LIKE \'authorization\'')) {
            Db::execute('ALTER TABLE `'.$ruleTable.'` ADD COLUMN `authorization` text NULL');
        }
        Db::transaction(function(){
            // Creator cannot be recovered safely. Quarantine only unowned active work.
            $ids=Db::name('addon_six_client_care_rule')->whereNull('authorization')->column('id');
            if(!$ids) return;
            Db::name('addon_six_client_care_rule')->whereIn('id',$ids)->where('deleted_at',0)->where('last_error','<>','历史规则缺少授权上下文，请由全站管理员复核并保存')
                ->update(['status'=>'paused','next_run_at'=>0,'last_error'=>'历史规则缺少授权上下文，请由全站管理员复核并保存','updated_at'=>time()]);
            Db::name('addon_six_client_care_delivery')->whereIn('rule_id',$ids)->where('status','pending')
                ->update(['status'=>'cancelled','reason'=>'历史规则待管理员复核授权','finished_at'=>time()]);
            Db::name('addon_six_client_care_run')->whereIn('rule_id',$ids)->whereIn('status',['building','ready'])
                ->update(['status'=>'cancelled','reason'=>'历史规则待管理员复核授权','finished_at'=>time()]);
        });
    }
    public static function pauseAll(): void
    {
        Db::transaction(function () {
            // Dispatch commits under the rule row lock before contacting a
            // provider. Take the same locks, then a current read of sending
            // work: an old transaction snapshot must not miss a committed send.
            Db::name('addon_six_client_care_rule')->where('deleted_at',0)->order('id')->lock(true)->column('id');
            if (Db::name('addon_six_client_care_delivery')->where('status','sending')->lock(true)->find()) {
                throw new \RuntimeException('仍有关怀投递正在执行，请待结果回写后再卸载；未取消或重发通知');
            }
            Db::name('addon_six_client_care_rule')->where('deleted_at',0)->update(['status'=>'paused','next_run_at'=>0,'updated_at'=>time()]);
            Db::name('addon_six_client_care_delivery')->where('status','pending')->update(['status'=>'cancelled','reason'=>'插件停用或卸载','finished_at'=>time()]);
            Db::name('addon_six_client_care_run')->whereIn('status',['building','ready'])->update(['status'=>'cancelled','finished_at'=>time()]);
        });
    }
}
