<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Unit\Writer;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\DriverInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\Writer\DumpWriter;

class DumpWriterTest extends TestCase
{
    private const VAR_PATH = '/magento/var/';

    public function testInvalidFileNamesAreRejected(): void
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->never())->method('getDirectoryWrite');
        $dumpWriter = new DumpWriter($filesystem);

        $invalidFileNames = [
            '../evil.html',
            'a/b.html',
            'a\\b.html',
            'evil.php',
            'evil.php.html',
            "evil.html\n",
            "evil\0.html",
            '',
        ];

        foreach ($invalidFileNames as $fileName) {
            try {
                $dumpWriter->writeContent($fileName, 'content');
                $this->fail('File name was accepted: ' . addcslashes($fileName, "\0..\37"));
            } catch (FileSystemException $exception) {
                $this->assertStringContainsString('Invalid CMS dump file name', $exception->getMessage());
            }
        }
    }

    public function testValidFileNameIsWrittenToOutputFolder(): void
    {
        $varDirectory = $this->createVarDirectory(true, self::VAR_PATH . 'cms-output');
        $varDirectory->expects($this->once())
            ->method('writeFile')
            ->with('cms-output/cms-page-1-home.html', '<p>content</p>');

        $this->createDumpWriter($varDirectory)->writeContent('cms-page-1-home.html', '<p>content</p>');
    }

    public function testWriteContentSkipsSafetyCheckWhenOutputFolderDoesNotExist(): void
    {
        $varDirectory = $this->createVarDirectory(false, self::VAR_PATH . 'cms-output');
        $varDirectory->expects($this->never())->method('getDriver');
        $varDirectory->expects($this->once())
            ->method('writeFile')
            ->with('cms-output/cms-block-2-footer.html', 'footer');

        $this->createDumpWriter($varDirectory)->writeContent('cms-block-2-footer.html', 'footer');
    }

    public function testCleanDeletesAndRecreatesExistingOutputFolder(): void
    {
        $varDirectory = $this->createVarDirectory(true, self::VAR_PATH . 'cms-output');
        $varDirectory->expects($this->once())->method('delete')->with('cms-output');
        $varDirectory->expects($this->once())->method('create')->with('cms-output');

        $this->createDumpWriter($varDirectory)->clean();
    }

    public function testCleanOnlyCreatesMissingOutputFolder(): void
    {
        $varDirectory = $this->createVarDirectory(false, self::VAR_PATH . 'cms-output');
        $varDirectory->expects($this->never())->method('delete');
        $varDirectory->expects($this->once())->method('create')->with('cms-output');

        $this->createDumpWriter($varDirectory)->clean();
    }

    public function testCleanRefusesRedirectedOutputFolder(): void
    {
        $varDirectory = $this->createVarDirectory(true, '/etc');
        $varDirectory->expects($this->never())->method('delete');
        $varDirectory->expects($this->never())->method('create');

        $this->expectException(FileSystemException::class);
        $this->expectExceptionMessage('refusing to use it');
        $this->createDumpWriter($varDirectory)->clean();
    }

    public function testWriteContentRefusesRedirectedOutputFolder(): void
    {
        $varDirectory = $this->createVarDirectory(true, '/etc');
        $varDirectory->expects($this->never())->method('writeFile');

        $this->expectException(FileSystemException::class);
        $this->expectExceptionMessage('refusing to use it');
        $this->createDumpWriter($varDirectory)->writeContent('cms-page-1-home.html', 'content');
    }

    private function createDumpWriter(WriteInterface $varDirectory): DumpWriter
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->with(DirectoryList::VAR_DIR)->willReturn($varDirectory);

        return new DumpWriter($filesystem);
    }

    /**
     * @return WriteInterface&MockObject
     */
    private function createVarDirectory(bool $outputFolderExists, string $outputFolderRealPath): WriteInterface
    {
        $driver = $this->createMock(DriverInterface::class);
        $driver->method('getRealPath')->willReturnCallback(
            fn (string $path) => $path === self::VAR_PATH ? rtrim(self::VAR_PATH, '/') : $outputFolderRealPath
        );

        $varDirectory = $this->createMock(WriteInterface::class);
        $varDirectory->method('isExist')->with('cms-output')->willReturn($outputFolderExists);
        $varDirectory->method('getDriver')->willReturn($driver);
        $varDirectory->method('getAbsolutePath')->willReturnCallback(
            fn (?string $path = null) => self::VAR_PATH . (string)$path
        );

        return $varDirectory;
    }
}
