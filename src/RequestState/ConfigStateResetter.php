<?php
declare(strict_types=1);

namespace wise\config\RequestState;

use wise\config\bridge\TpConfigBridge;
use wise\config\ConfigManager;
use wise\support\contracts\RequestStateResetterInterface;

/**
 * ConfigManager 请求级状态重置器
 *
 * `ConfigManager` 是容器单例，常驻进程下不随请求重建，其请求级字段必须每请求清理：
 *   - `chainCache`        键为 "namespace:group:key" 的解析结果缓存；
 *   - `currentNamespace`  链式 API 的作用域；
 *   - `lastConfigId`      单次比较用的临时 ID；
 *   - `onlyPublic`        可见性过滤开关（泄漏会导致后续请求漏读私有配置）。
 *
 * 解析器、类型处理器等**构造期依赖不在重置范围**（它们本身无请求状态）。
 * 具体语义见 {@see ConfigManager::resetRequestState()}。
 *
 * TP Config 桥接注入的全局配置同样属于请求级状态：常驻运行时必须在请求结束时
 * 恢复注入前快照，否则被删除/改名的配置键会跨请求滞留。
 *
 * @package wise\config\RequestState
 */
class ConfigStateResetter implements RequestStateResetterInterface
{
    /**
     * {@inheritDoc}
     */
    public function resetRequestState(): void
    {
        if (!function_exists('app')) {
            return;
        }

        try {
            $container = app();
        } catch (\Throwable) {
            return;
        }

        if ($container->exists(TpConfigBridge::class)) {
            try {
                $bridge = $container->make(TpConfigBridge::class);
                if ($bridge instanceof TpConfigBridge) {
                    $bridge->restoreConfig();
                }
            } catch (\Throwable) {
            }
        }

        if (!$container->exists(ConfigManager::class)) {
            return;
        }

        $instance = $container->make(ConfigManager::class);

        if ($instance instanceof ConfigManager) {
            $instance->resetRequestState();
        }
    }
}
