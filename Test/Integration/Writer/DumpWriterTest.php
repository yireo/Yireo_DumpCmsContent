<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration\Writer;

use Magento\Framework\Exception\FileSystemException;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\Test\Integration\CmsContentTrait;
use Yireo\DumpCmsContent\Writer\DumpWriter;

class DumpWriterTest extends TestCase
{
    use CmsContentTrait;

    private const TARGET_FOLDER = 'yireo-dump-symlink-target';

    protected function setUp(): void
    {
        $this->removeOutputFolder();
    }

    protected function tearDown(): void
    {
        $this->removeOutputFolder();
        $this->getVarDirectory()->delete(self::TARGET_FOLDER);
    }

    public function testWriteContentCreatesMissingOutputFolder(): void
    {
        $this->getDumpWriter()->writeContent('cms-page-1-home.html', 'home');

        $this->assertSame('home', $this->getVarDirectory()->readFile(DumpWriter::OUTPUT_FOLDER . '/cms-page-1-home.html'));
    }

    public function testCleanEmptiesOutputFolder(): void
    {
        $this->getVarDirectory()->writeFile(DumpWriter::OUTPUT_FOLDER . '/other.txt', 'other');

        $this->getDumpWriter()->clean();

        $this->assertTrue($this->getVarDirectory()->isDirectory(DumpWriter::OUTPUT_FOLDER));
        $this->assertSame([], $this->getDumpedFiles());
    }

    public function testSymlinkedOutputFolderIsRefused(): void
    {
        $varDirectory = $this->getVarDirectory();
        $varDirectory->writeFile(self::TARGET_FOLDER . '/keep.txt', 'keep');
        $this->createOutputSymlink($varDirectory->getAbsolutePath(self::TARGET_FOLDER));

        foreach (['clean', 'writeContent'] as $method) {
            try {
                $method === 'clean'
                    ? $this->getDumpWriter()->clean()
                    : $this->getDumpWriter()->writeContent('cms-page-1-home.html', 'home');
                $this->fail('Symlinked output folder was accepted by ' . $method . '()');
            } catch (FileSystemException $exception) {
                $this->assertStringContainsString('refusing to use it', $exception->getMessage());
            }
        }

        $this->assertSame([self::TARGET_FOLDER . '/keep.txt'], $varDirectory->read(self::TARGET_FOLDER));
        $this->assertSame('keep', $varDirectory->readFile(self::TARGET_FOLDER . '/keep.txt'));
    }

    public function testDanglingSymlinkedOutputFolderIsRefused(): void
    {
        $varDirectory = $this->getVarDirectory();
        $this->createOutputSymlink($varDirectory->getAbsolutePath(self::TARGET_FOLDER));

        foreach (['clean', 'writeContent'] as $method) {
            try {
                $method === 'clean'
                    ? $this->getDumpWriter()->clean()
                    : $this->getDumpWriter()->writeContent('cms-page-1-home.html', 'home');
                $this->fail('Dangling symlinked output folder was accepted by ' . $method . '()');
            } catch (FileSystemException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }

        $this->assertFalse($varDirectory->isExist(self::TARGET_FOLDER));
    }

    private function createOutputSymlink(string $target): void
    {
        $link = $this->getVarDirectory()->getAbsolutePath(DumpWriter::OUTPUT_FOLDER);
        $this->assertTrue(symlink(rtrim($target, '/'), $link), 'Could not create symlink');
    }

    private function removeOutputFolder(): void
    {
        $link = $this->getVarDirectory()->getAbsolutePath(DumpWriter::OUTPUT_FOLDER);
        if (is_link($link)) {
            unlink($link);
            return;
        }

        $this->getVarDirectory()->delete(DumpWriter::OUTPUT_FOLDER);
    }

    private function getDumpWriter(): DumpWriter
    {
        return Bootstrap::getObjectManager()->get(DumpWriter::class);
    }
}
