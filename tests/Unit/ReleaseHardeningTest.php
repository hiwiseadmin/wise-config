<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use think\Container;
use think\facade\Config;
use wise\config\bridge\TpConfigBridge;
use wise\config\ConfigManager;
use wise\config\model\DictItem;

/**
 * 发布审核修复项的回归测试（不依赖数据库）
 */
class ReleaseHardeningTest extends TestCase
{
    private function invoke(object $object, string $method, array $args = []): mixed
    {
        $ref = new \ReflectionMethod($object, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    private function manager(): ConfigManager
    {
        return new ConfigManager();
    }

    public function testRegexFallbackRemovesStyleExpression(): void
    {
        $manager = $this->manager();
        $html = '<div style="width:expression(alert(1))">x</div>';
        $this->assertStringNotContainsString('expression(', $this->invoke($manager, 'sanitizeHtmlWithRegex', [$html]));
    }

    public function testRegexFallbackRemovesDangerousUrlInStyle(): void
    {
        $manager = $this->manager();
        $html = '<div style="background:url(javascript:alert(1))">x</div>';
        $this->assertStringNotContainsString('javascript:', $this->invoke($manager, 'sanitizeHtmlWithRegex', [$html]));
    }

    public function testSvgDataUriIsDangerousProtocol(): void
    {
        $manager = $this->manager();
        $this->assertTrue($this->invoke($manager, 'hasDangerousProtocol', ['data:image/svg+xml;base64,PHN2Zz4=']));
        $this->assertFalse($this->invoke($manager, 'hasDangerousProtocol', ['https://example.com/a.png']));
    }

    public function testClearInheritanceChainClearsPublicScopedCache(): void
    {
        Container::getInstance()->instance('cache', new \Tests\Support\Facade\MockCache());
        $manager = $this->manager();
        $ref = new \ReflectionProperty($manager, 'chainCache');
        $ref->setAccessible(true);
        $ref->setValue($manager, [
            'default:system:site_name'    => 'private-value',
            'pub:default:system:site_name' => 'public-value',
        ]);

        $this->invoke($manager, 'clearInheritanceChain', ['site_name', 'default', 'system']);

        $this->assertSame([], $ref->getValue($manager));
    }

    public function testTpConfigBridgeRestoreKeepsOriginalSubtree(): void
    {
        Container::getInstance()->instance('config', new \think\Config());
        Config::set(['system' => ['from_file' => 'original']], 'wise');

        $manager = $this->manager();
        $bridge = new TpConfigBridge($manager);
        $this->invoke($bridge, 'snapshotPrefix', ['wise', ['system']]);

        Config::set(['system' => ['site_name' => 'injected']], 'wise');
        $bridge->removeFromConfig();

        $this->assertSame('original', Config::get('wise.system.from_file'));
        $this->assertNull(Config::get('wise.system.site_name'));
    }

    public function testDictItemParentLabelCacheCanBeCleared(): void
    {
        $ref = new \ReflectionProperty(DictItem::class, 'parentLabelCache');
        $ref->setAccessible(true);
        $ref->setValue(null, ['k' => 'v']);
        DictItem::clearParentLabelCache();
        $this->assertSame([], $ref->getValue());
    }
}
