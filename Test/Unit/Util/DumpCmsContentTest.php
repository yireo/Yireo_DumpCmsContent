<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Unit\Util;

use Generator;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Framework\Exception\FileSystemException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\DataProvider\CmsBlockProvider;
use Yireo\DumpCmsContent\DataProvider\CmsPageProvider;
use Yireo\DumpCmsContent\Util\DumpCmsContent;
use Yireo\DumpCmsContent\Util\FileNameGenerator;
use Yireo\DumpCmsContent\Writer\DumpWriter;

class DumpCmsContentTest extends TestCase
{
    /**
     * @var CmsBlockProvider&MockObject
     */
    private CmsBlockProvider $cmsBlockProvider;

    /**
     * @var CmsPageProvider&MockObject
     */
    private CmsPageProvider $cmsPageProvider;

    /**
     * @var DumpWriter&MockObject
     */
    private DumpWriter $dumpWriter;

    protected function setUp(): void
    {
        $this->cmsBlockProvider = $this->createMock(CmsBlockProvider::class);
        $this->cmsPageProvider = $this->createMock(CmsPageProvider::class);
        $this->dumpWriter = $this->createMock(DumpWriter::class);
    }

    public function testBlocksAndPagesAreWrittenAfterCleaning(): void
    {
        $this->setBlocks([$this->createBlock(3, 'footer', '<p>footer</p>')]);
        $this->setPages([$this->createPage(7, 'customer/faq', '<h1>FAQ</h1>')]);

        $calls = [];
        $this->dumpWriter->expects($this->once())->method('clean')->willReturnCallback(
            function () use (&$calls) {
                $calls[] = ['clean'];
            }
        );
        $this->dumpWriter->expects($this->exactly(2))->method('writeContent')->willReturnCallback(
            function (string $fileName, string $content) use (&$calls) {
                $calls[] = [$fileName, $content];
            }
        );

        $count = $this->createDumpCmsContent()->execute();

        $this->assertSame(2, $count);
        $this->assertSame([
            ['clean'],
            ['cms-block-3-footer.html', '<p>footer</p>'],
            ['cms-page-7-customer_faq.html', '<h1>FAQ</h1>'],
        ], $calls);
    }

    public function testEmptyContentIsSkippedAndNotCounted(): void
    {
        $this->setBlocks([$this->createBlock(1, 'empty', ''), $this->createBlock(2, 'filled', 'filled')]);
        $this->setPages([$this->createPage(3, 'empty-page', '')]);

        $this->dumpWriter->expects($this->once())
            ->method('writeContent')
            ->with('cms-block-2-filled.html', 'filled');

        $this->assertSame(1, $this->createDumpCmsContent()->execute());
    }

    public function testNothingIsWrittenWithoutContent(): void
    {
        $this->setBlocks([]);
        $this->setPages([]);

        $this->dumpWriter->expects($this->once())->method('clean');
        $this->dumpWriter->expects($this->never())->method('writeContent');

        $this->assertSame(0, $this->createDumpCmsContent()->execute());
    }

    public function testIncludeInactiveFlagIsPassedToProviders(): void
    {
        foreach ([false, true] as $includeInactive) {
            $this->setUp();
            $this->cmsBlockProvider->expects($this->once())
                ->method('getCmsBlocks')
                ->with($includeInactive)
                ->willReturn($this->toGenerator([]));
            $this->cmsPageProvider->expects($this->once())
                ->method('getCmsPages')
                ->with($includeInactive)
                ->willReturn($this->toGenerator([]));

            $this->createDumpCmsContent()->execute($includeInactive);
        }
    }

    public function testInactiveContentIsExcludedByDefault(): void
    {
        $this->cmsBlockProvider->expects($this->once())
            ->method('getCmsBlocks')
            ->with(false)
            ->willReturn($this->toGenerator([]));
        $this->cmsPageProvider->expects($this->once())
            ->method('getCmsPages')
            ->with(false)
            ->willReturn($this->toGenerator([]));

        $this->createDumpCmsContent()->execute();
    }

    public function testWriterExceptionIsPassedOn(): void
    {
        $this->setBlocks([$this->createBlock(1, 'footer', 'footer')]);
        $this->setPages([]);
        $this->dumpWriter->method('writeContent')->willThrowException(new FileSystemException(__('Disk full')));

        $this->expectException(FileSystemException::class);
        $this->expectExceptionMessage('Disk full');
        $this->createDumpCmsContent()->execute();
    }

    private function createDumpCmsContent(): DumpCmsContent
    {
        return new DumpCmsContent(
            $this->cmsBlockProvider,
            $this->cmsPageProvider,
            $this->dumpWriter,
            new FileNameGenerator()
        );
    }

    /**
     * @param BlockInterface[] $blocks
     */
    private function setBlocks(array $blocks): void
    {
        $this->cmsBlockProvider->method('getCmsBlocks')->willReturn($this->toGenerator($blocks));
    }

    /**
     * @param PageInterface[] $pages
     */
    private function setPages(array $pages): void
    {
        $this->cmsPageProvider->method('getCmsPages')->willReturn($this->toGenerator($pages));
    }

    /**
     * @param object[] $items
     */
    private function toGenerator(array $items): Generator
    {
        yield from $items;
    }

    private function createBlock(int $id, string $identifier, string $content): BlockInterface
    {
        $block = $this->createMock(BlockInterface::class);
        $block->method('getId')->willReturn($id);
        $block->method('getIdentifier')->willReturn($identifier);
        $block->method('getContent')->willReturn($content);

        return $block;
    }

    private function createPage(int $id, string $identifier, string $content): PageInterface
    {
        $page = $this->createMock(PageInterface::class);
        $page->method('getId')->willReturn($id);
        $page->method('getIdentifier')->willReturn($identifier);
        $page->method('getContent')->willReturn($content);

        return $page;
    }
}
