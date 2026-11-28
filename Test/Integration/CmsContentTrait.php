<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\BlockFactory;
use Magento\Cms\Model\PageFactory;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Yireo\DumpCmsContent\Writer\DumpWriter;

trait CmsContentTrait
{
    /**
     * @param int[] $storeIds
     */
    private function createBlock(
        string $identifier,
        string $content,
        array $storeIds = [0],
        bool $active = true
    ): BlockInterface {
        $block = Bootstrap::getObjectManager()->get(BlockFactory::class)->create();
        $block->setIdentifier($identifier);
        $block->setTitle($identifier);
        $block->setContent($content);
        $block->setIsActive($active);
        $block->setData('store_id', $storeIds);

        return Bootstrap::getObjectManager()->get(BlockRepositoryInterface::class)->save($block);
    }

    private function createPage(string $identifier, string $content, bool $active = true): PageInterface
    {
        $page = Bootstrap::getObjectManager()->get(PageFactory::class)->create();
        $page->setIdentifier($identifier);
        $page->setTitle($identifier);
        $page->setContent($content);
        $page->setIsActive($active);
        $page->setData('store_id', [0]);

        return Bootstrap::getObjectManager()->get(PageRepositoryInterface::class)->save($page);
    }

    private function getFile(string $prefix, int $entityId, string $safeIdentifier): string
    {
        return DumpWriter::OUTPUT_FOLDER . '/' . $prefix . '-' . $entityId . '-' . $safeIdentifier . '.html';
    }

    /**
     * @return string[]
     */
    private function getDumpedFiles(): array
    {
        $varDirectory = $this->getVarDirectory();
        if (!$varDirectory->isExist(DumpWriter::OUTPUT_FOLDER)) {
            return [];
        }

        return $varDirectory->read(DumpWriter::OUTPUT_FOLDER);
    }

    private function getVarDirectory(): WriteInterface
    {
        return $this->getFilesystem()->getDirectoryWrite(DirectoryList::VAR_DIR);
    }

    private function getFilesystem(): Filesystem
    {
        return Bootstrap::getObjectManager()->get(Filesystem::class);
    }
}
