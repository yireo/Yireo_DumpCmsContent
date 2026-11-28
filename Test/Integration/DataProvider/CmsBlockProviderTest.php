<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration\DataProvider;

use Magento\Cms\Api\Data\BlockInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\DataProvider\CmsBlockProvider;
use Yireo\DumpCmsContent\Test\Integration\CmsContentTrait;

/**
 * @magentoDbIsolation enabled
 */
class CmsBlockProviderTest extends TestCase
{
    use CmsContentTrait;

    public function testInactiveBlocksAreOnlyReturnedWhenRequested(): void
    {
        $active = $this->createBlock('yireo-dump-provider-active', 'active');
        $inactive = $this->createBlock('yireo-dump-provider-inactive', 'inactive', [0], false);
        $provider = Bootstrap::getObjectManager()->create(CmsBlockProvider::class);

        $ids = $this->getIds($provider->getCmsBlocks());
        $this->assertContains((int)$active->getId(), $ids);
        $this->assertNotContains((int)$inactive->getId(), $ids);

        $ids = $this->getIds($provider->getCmsBlocks(true));
        $this->assertContains((int)$active->getId(), $ids);
        $this->assertContains((int)$inactive->getId(), $ids);

        $ids = $this->getIds($provider->getCmsBlocks());
        $this->assertNotContains((int)$inactive->getId(), $ids);
    }

    public function testEveryBlockIsReturnedOnce(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->createBlock('yireo-dump-provider-' . $i, 'block ' . $i);
        }

        $ids = $this->getIds(Bootstrap::getObjectManager()->create(CmsBlockProvider::class)->getCmsBlocks(true));

        $this->assertSame(array_values(array_unique($ids)), $ids);
    }

    /**
     * @param iterable<BlockInterface> $blocks
     * @return int[]
     */
    private function getIds(iterable $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            $ids[] = (int)$block->getId();
        }

        return $ids;
    }
}
