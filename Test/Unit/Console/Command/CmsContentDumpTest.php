<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Unit\Console\Command;

use Magento\Framework\Console\Cli;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\DumpCmsContent\Console\Command\CmsContentDump;
use Yireo\DumpCmsContent\Util\DumpCmsContent;

class CmsContentDumpTest extends TestCase
{
    public function testConfiguration(): void
    {
        $command = new CmsContentDump($this->createMock(DumpCmsContent::class));

        $this->assertSame('cms:dump', $command->getName());
        $this->assertTrue($command->getDefinition()->hasOption('include-inactive'));
        $this->assertFalse($command->getDefinition()->getOption('include-inactive')->acceptValue());
    }

    public function testExecuteWithoutOptionExcludesInactiveContent(): void
    {
        $dumpCmsContent = $this->createMock(DumpCmsContent::class);
        $dumpCmsContent->expects($this->once())->method('execute')->with(false)->willReturn(3);

        $commandTester = new CommandTester(new CmsContentDump($dumpCmsContent));
        $status = $commandTester->execute([]);

        $this->assertSame(Cli::RETURN_SUCCESS, $status);
        $this->assertStringContainsString('Dumping CMS content to var/cms-output', $commandTester->getDisplay());
        $this->assertStringContainsString('Files written: 3', $commandTester->getDisplay());
    }

    public function testExecuteWithOptionIncludesInactiveContent(): void
    {
        $dumpCmsContent = $this->createMock(DumpCmsContent::class);
        $dumpCmsContent->expects($this->once())->method('execute')->with(true)->willReturn(5);

        $commandTester = new CommandTester(new CmsContentDump($dumpCmsContent));
        $status = $commandTester->execute(['--include-inactive' => true]);

        $this->assertSame(Cli::RETURN_SUCCESS, $status);
        $this->assertStringContainsString('Files written: 5', $commandTester->getDisplay());
    }
}
