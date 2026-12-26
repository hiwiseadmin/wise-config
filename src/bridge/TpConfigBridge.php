<?php
declare(strict_types=1);

namespace wise\config\bridge;

use wise\config\ConfigManager;
use wise\config\model\ConfigModel;
use think\facade\Config;

/**
 * ThinkPHP Config 桥接器
 *
 * 将 WiseConfig 的运行时配置注入到 think\Config 中，
 * 使第三方包可以通过 config('wise.xxx') 访问动态配置。
 *
 * @example
 *   $bridge = app('wise.config.tp_config_bridge');
 *   $count = $bridge->injectToConfig('default', 'wise');
 *   // 之后可通过 config('wise.system.site_name') 获取配置
 */
class TpConfigBridge
{
    /** @var ConfigManager 配置管理器 */
    protected ConfigManager $manager;

    /** @var array<string, array<string, mixed>|null> 注入前的 think\Config 快照（按前缀隔离） */
    protected array $configSnapshots = [];

    /** @var array<string, array<string, true>> 本次注入触及的顶层键（恢复时置空） */
    protected array $injectedRoots = [];

    /**
     * @param ConfigManager $manager 配置管理器实例
     */
    public function __construct(ConfigManager $manager)
    {
        $this->manager = $manager;
    }

    /**
     * 将指定 namespace 的配置注入到 think\Config
     *
     * 从数据库读取指定 namespace 下所有启用状态的配置，
     * 按 group.key 层级结构重组后写入 think\Config。
     *
     * @param string|null $namespace  命名空间，null=当前作用域
     * @param string      $prefix     注入前缀，如 'wise' → config('wise.system.site_name')
     * @param bool|null   $onlyPublic 仅注入公开配置；null=读取 filter_private_on_read 配置
     * @return int 注入的配置数量
     */
    public function injectToConfig(?string $namespace = null, string $prefix = 'wise', ?bool $onlyPublic = null): int
    {
        $ns = $namespace ?? $this->manager->getCurrentNamespace();
        $publicOnly = $onlyPublic ?? (bool) config('wise-config.filter_private_on_read', false);

        $inject = function () use ($ns, $prefix, $publicOnly): int {
            $query = ConfigModel::where('namespace', $ns)
                ->where('status', 1);
            if ($publicOnly) {
                $query->where('visibility', 1);
            }
            $configs = $query->order('group', 'asc')
                ->order('sort', 'asc')
                ->select();

            $data = [];
            $count = 0;

            foreach ($configs as $config) {
                $group  = $config->group;
                $key    = $config->key;
                $dotKey = $group . '.' . $key;

                $value = $this->manager->decode($config->value, (string) $config->type);

                $this->setNestedValue($data, explode('.', $dotKey), $value);
                $count++;
            }

            $this->snapshotPrefix($prefix, array_keys($data));

            if ($prefix !== '' && !empty($data)) {
                Config::set($data, $prefix);
            } elseif ($prefix === '') {
                foreach ($data as $k => $v) {
                    Config::set($v, $k);
                }
            }

            return $count;
        };

        return $namespace !== null
            ? $this->manager->withNamespace($namespace, $inject)
            : $inject();
    }

    /**
     * 记录注入前的配置快照（同一前缀仅记录首次）
     *
     * @param string   $prefix 注入前缀
     * @param string[] $roots  本次注入的顶层键
     * @return void
     */
    protected function snapshotPrefix(string $prefix, array $roots): void
    {
        if (!isset($this->configSnapshots[$prefix])) {
            $original = $prefix === '' ? [] : Config::get($prefix);
            $this->configSnapshots[$prefix] = is_array($original) ? $original : null;
            $this->injectedRoots[$prefix] = [];
            if ($prefix === '') {
                foreach ($roots as $key) {
                    $this->configSnapshots[$prefix][$key] = Config::get($key);
                }
            }
        }
        foreach ($roots as $key) {
            $this->injectedRoots[$prefix][$key] = true;
        }
    }

    /**
     * 恢复注入前的 think\Config 状态
     *
     * TP8 Config::set() 对 name 使用 array_merge，无法删除已注入的键；
     * 这里把注入触及的顶层键置空，再用快照中的原值覆盖，达到等价恢复。
     *
     * @param string|null $prefix 注入前缀，null=全部
     * @return void
     */
    public function restoreConfig(?string $prefix = null): void
    {
        $prefixes = $prefix === null ? array_keys($this->configSnapshots) : [$prefix];
        foreach ($prefixes as $p) {
            if (!isset($this->configSnapshots[$p])) {
                continue;
            }

            $restore = [];
            foreach (array_keys($this->injectedRoots[$p] ?? []) as $key) {
                $restore[$key] = null;
            }
            foreach ($this->configSnapshots[$p] ?? [] as $key => $value) {
                $restore[$key] = $value;
            }

            if ($p !== '') {
                Config::set($restore, $p);
            } elseif (!empty($restore)) {
                Config::set($restore);
            }

            unset($this->configSnapshots[$p], $this->injectedRoots[$p]);
        }
    }

    /**
     * 从 think\Config 中移除注入的配置（恢复注入前快照）
     *
     * @param string $prefix 注入时的前缀
     * @return void
     */
    public function removeFromConfig(string $prefix = 'wise'): void
    {
        $this->restoreConfig($prefix);
    }

    /**
     * 递归设置嵌套数组值
     *
     * 将点分隔的键路径转为嵌套数组结构。
     *
     * @param array  $array 目标数组（引用传递）
     * @param array  $keys  键路径数组
     * @param mixed  $value 配置值
     * @return void
     */
    protected function setNestedValue(array &$array, array $keys, $value): void
    {
        $key = array_shift($keys);
        if (empty($keys)) {
            $array[$key] = $value;
        } else {
            if (!isset($array[$key]) || !is_array($array[$key])) {
                $array[$key] = [];
            }
            $this->setNestedValue($array[$key], $keys, $value);
        }
    }
}
