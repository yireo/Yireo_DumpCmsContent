<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\Util\DumpCmsContent;
use Yireo\DumpCmsContent\Writer\DumpWriter;

/**
 * @magentoDbIsolation enabled
 */
class DumpCmsContentTest extends TestCase
{
    use CmsContentTrait;

    public function testDumpOnlyWritesInsideOutputFolder(): void
    {
        $block = $this->createBlock('x/../../../pub/yireo-dump-evil', '<p class="evil">evil</p>', [0]);

        $this->getDumpCmsContent()->execute();

        $file = $this->getFile('cms-block', (int)$block->getId(), 'x_pub_yireo-dump-evil');
        $this->assertSame('<p class="evil">evil</p>', $this->getVarDirectory()->readFile($file));

        $rootDirectory = $this->getFilesystem()->getDirectoryRead(DirectoryList::ROOT);
        $this->assertFalse($rootDirectory->isExist('pub/yireo-dump-evil.html'));

        foreach ($this->getVarDirectory()->read(DumpWriter::OUTPUT_FOLDER) as $path) {
            $this->assertMatchesRegularExpression('#^cms-output/cms-(block|page)-\d+-[a-zA-Z0-9_-]+\.html$#', $path);
        }
    }

    public function testInactiveContentIsOnlyDumpedWhenRequested(): void
    {
        $page = $this->createPage('yireo-dump-inactive', '<p>inactive</p>', false);
        $file = $this->getFile('cms-page', (int)$page->getId(), 'yireo-dump-inactive');

        $this->getDumpCmsContent()->execute();
        $this->assertFalse($this->getVarDirectory()->isExist($file));

        $this->getDumpCmsContent()->execute(true);
        $this->assertTrue($this->getVarDirectory()->isExist($file));
    }

    public function testInactiveBlockIsOnlyDumpedWhenRequested(): void
    {
        $block = $this->createBlock('yireo-dump-inactive-block', '<p>inactive block</p>', [0], false);
        $file = $this->getFile('cms-block', (int)$block->getId(), 'yireo-dump-inactive-block');

        $this->getDumpCmsContent()->execute();
        $this->assertFalse($this->getVarDirectory()->isExist($file));

        $this->getDumpCmsContent()->execute(true);
        $this->assertSame('<p>inactive block</p>', $this->getVarDirectory()->readFile($file));
    }

    public function testSameIdentifierInDifferentStoresWritesSeparateFiles(): void
    {
        $block1 = $this->createBlock('yireo-dump-footer', 'footer all stores', [0]);
        $block2 = $this->createBlock('yireo-dump-footer', 'footer default store', [1]);

        $this->getDumpCmsContent()->execute();

        $varDirectory = $this->getVarDirectory();
        $this->assertSame(
            'footer all stores',
            $varDirectory->readFile($this->getFile('cms-block', (int)$block1->getId(), 'yireo-dump-footer'))
        );
        $this->assertSame(
            'footer default store',
            $varDirectory->readFile($this->getFile('cms-block', (int)$block2->getId(), 'yireo-dump-footer'))
        );
    }

    public function testPageIdentifierWithSubfolderIsFlattened(): void
    {
        $page = $this->createPage('yireo-dump/customer/faq', '<h1>FAQ</h1>');

        $this->getDumpCmsContent()->execute();

        $this->assertSame(
            '<h1>FAQ</h1>',
            $this->getVarDirectory()->readFile(
                $this->getFile('cms-page', (int)$page->getId(), 'yireo-dump_customer_faq')
            )
        );
    }

    public function testReturnedCountMatchesFilesOnDisk(): void
    {
        $this->createBlock('yireo-dump-count-block', 'block');
        $this->createPage('yireo-dump-count-page', 'page');
        $this->createPage('yireo-dump-count-inactive', 'inactive', false);

        $count = $this->getDumpCmsContent()->execute();
        $this->assertGreaterThanOrEqual(2, $count);
        $this->assertCount($count, $this->getDumpedFiles());

        $countWithInactive = $this->getDumpCmsContent()->execute(true);
        $this->assertSame($count + 1, $countWithInactive);
        $this->assertCount($countWithInactive, $this->getDumpedFiles());
    }

    public function testContentIsWrittenRawWithoutParsingDirectives(): void
    {
        $content = '<div class="bg-red-500">{{widget type="Magento\\Cms\\Block\\Widget\\Block" block_id="footer"}}'
            . '<img src="{{media url="wysiwyg/x.png"}}"/></div>';
        $page = $this->createPage('yireo-dump-directives', $content);

        $this->getDumpCmsContent()->execute();

        $this->assertSame(
            $content,
            $this->getVarDirectory()->readFile($this->getFile('cms-page', (int)$page->getId(), 'yireo-dump-directives'))
        );
    }

    public function testStaleFilesAreRemoved(): void
    {
        $staleFile = $this->getFile('cms-page', 999999, 'stale');
        $this->getVarDirectory()->writeFile($staleFile, 'stale');

        $this->getDumpCmsContent()->execute();

        $this->assertFalse($this->getVarDirectory()->isExist($staleFile));
    }

    public function testEmptyContentIsSkipped(): void
    {
        $block = $this->createBlock('yireo-dump-empty', '', [0]);

        $this->getDumpCmsContent()->execute();

        $this->assertFalse(
            $this->getVarDirectory()->isExist($this->getFile('cms-block', (int)$block->getId(), 'yireo-dump-empty'))
        );
    }

    private function getDumpCmsContent(): DumpCmsContent
    {
        return Bootstrap::getObjectManager()->get(DumpCmsContent::class);
    }
}
