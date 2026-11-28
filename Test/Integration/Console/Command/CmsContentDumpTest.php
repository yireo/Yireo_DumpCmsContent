<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration\Console\Command;

use Magento\Framework\Console\Cli;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\DumpCmsContent\Console\Command\CmsContentDump;
use Yireo\DumpCmsContent\Test\Integration\CmsContentTrait;

/**
 * @magentoDbIsolation enabled
 */
class CmsContentDumpTest extends TestCase
{
    use CmsContentTrait;

    public function testCommandWritesFilesAndReportsCount(): void
    {
        $page = $this->createPage('yireo-dump-command-page', '<p class="text-blue-500">command</p>');
        $inactivePage = $this->createPage('yireo-dump-command-inactive', '<p>inactive</p>', false);
        $file = $this->getFile('cms-page', (int)$page->getId(), 'yireo-dump-command-page');
        $inactiveFile = $this->getFile('cms-page', (int)$inactivePage->getId(), 'yireo-dump-command-inactive');

        $commandTester = new CommandTester(Bootstrap::getObjectManager()->create(CmsContentDump::class));

        $this->assertSame(Cli::RETURN_SUCCESS, $commandTester->execute([]));
        $count = count($this->getDumpedFiles());
        $this->assertStringContainsString('Files written: ' . $count, $commandTester->getDisplay());
        $this->assertSame('<p class="text-blue-500">command</p>', $this->getVarDirectory()->readFile($file));
        $this->assertFalse($this->getVarDirectory()->isExist($inactiveFile));

        $this->assertSame(Cli::RETURN_SUCCESS, $commandTester->execute(['--include-inactive' => true]));
        $this->assertStringContainsString('Files written: ' . ($count + 1), $commandTester->getDisplay());
        $this->assertCount($count + 1, $this->getDumpedFiles());
        $this->assertTrue($this->getVarDirectory()->isExist($inactiveFile));
    }
}
