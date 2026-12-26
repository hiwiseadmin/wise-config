# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [1.0.4] - 2026-12-26

### 安全修复
- 私有配置历史禁止无 `config_id` 全表读取；回滚/分组管理/复制路径补齐可见性与归属校验。
- TP Config 桥接支持请求级快照恢复，且 HTTP 注入仅包含公开配置；命名空间白名单覆盖自动推断全部来源。
- HTML 正则降级分支补齐 style 表达式与 SVG data URI 过滤。

### 变更
- `topthink/think-migration` 由必需依赖改为可选依赖（仅执行包内迁移时需要）；升级后如未安装需按需 `composer require`。

### 修复
- 公开作用域继承链缓存写后失效；标签查询默认仅返回公开配置；删除配置补发 TagChanged 事件。
- 字典静态缓存纳入请求级重置；`config.tags` 列升级迁移补齐。

## [1.0.3] - 2026-11-25

### Security
- HTML 净化改为多级策略，修复属性分隔符与实体编码绕过；命名空间校验与请求头开关默认关闭。
- 配置鉴权默认拒绝；新增只读公开配置开关，公开/私有缓存隔离；字典重置增加环境护栏。

### Fixed
- 修复负缓存误判、继承链脏读、字典缓存误清、标签查询、树形输出、历史回滚与模糊搜索转义等问题。

### Changed
- 新增 `inheritance.apply_on_get` 开关；`config.tags` 列改为 text 以容纳长快照。

[1.0.3]: https://github.com/hiwiseadmin/wise-config/releases/tag/v1.0.3

[Unreleased]: https://github.com/hiwiseadmin/wise-config/compare/v1.0.4...HEAD
[1.0.4]: https://github.com/hiwiseadmin/wise-config/releases/tag/v1.0.4
