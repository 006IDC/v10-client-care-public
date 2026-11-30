<?php
namespace addon\six_client_care\service;

use think\facade\Db;

/** Whole-site delivery requires the native system administrator. */
final class Authorization
{
    public static function capture(): array
    {
        $authorization = ['admin_id' => (int) get_admin_id()];
        self::context(['authorization' => $authorization]);
        return $authorization;
    }

    public static function context(array $rule): void
    {
        $authorization = $rule['authorization'] ?? null;
        if (is_string($authorization)) {
            $authorization = json_decode($authorization, true);
        }
        if ((int) ($authorization['admin_id'] ?? 0) !== 1 ||
            !Db::name('admin')->where('id', 1)->where('status', 1)->find()) {
            throw new \InvalidArgumentException('规则须由有效的系统管理员复核保存');
        }
    }
}
