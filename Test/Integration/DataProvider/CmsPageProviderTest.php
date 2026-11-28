<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration\DataProvider;

use Magento\Cms\Api\Data\PageInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\DataProvider\CmsPageProvider;
use Yireo\DumpCmsContent\Test\Integration\CmsContentTrait;

/**
 * @magentoDbIsolation enabled
 */
class CmsPageProviderTest extends TestCase
{
    use CmsContentTrait;

    public function testInactivePagesAreOnlyReturnedWhenRequested(): void
    {
        $active = $this->createPage('yireo-dump-provider-active', 'active');
        $inactive = $this->createPage('yireo-dump-provider-inactive', 'inactive', false);
        $provider = Bootstrap::getObjectManager()->create(CmsPageProvider::class);

        $ids = $this->getIds($provider->getCmsPages());
        $this->assertContains((int)$active->getId(), $ids);
        $this->assertNotContains((int)$inactive->getId(), $ids);

        $ids = $this->getIds($provider->getCmsPages(true));
        $this->assertContains((int)$active->getId(), $ids);
        $this->assertContains((int)$inactive->getId(), $ids);

        $ids = $this->getIds($provider->getCmsPages());
        $this->assertNotContains((int)$inactive->getId(), $ids);
    }

    public function testEveryPageIsReturnedOnce(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->createPage('yireo-dump-provider-' . $i, 'page ' . $i);
        }

        $ids = $this->getIds(Bootstrap::getObjectManager()->create(CmsPageProvider::class)->getCmsPages(true));

        $this->assertSame(array_values(array_unique($ids)), $ids);
    }

    /**
     * @param iterable<PageInterface> $pages
     * @return int[]
     */
    private function getIds(iterable $pages): array
    {
        $ids = [];
        foreach ($pages as $page) {
            $ids[] = (int)$page->getId();
        }

        return $ids;
    }
}
