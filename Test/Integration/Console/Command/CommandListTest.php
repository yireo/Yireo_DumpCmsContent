<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\Console\Command\CmsContentDump;

class CommandListTest extends TestCase
{
    public function testCommandIsRegistered(): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $command = $commands['yireo_dumpcmscontent_cms_content_dump'] ?? null;

        $this->assertInstanceOf(CmsContentDump::class, $command);
        $this->assertSame('cms:dump', $command->getName());
    }

    public function testDumpCmsContentIsInjectedAsProxy(): void
    {
        $arguments = Bootstrap::getObjectManager()->get(ObjectManagerConfig::class)
            ->getArguments(CmsContentDump::class);

        $this->assertSame(
            'Yireo\\DumpCmsContent\\Util\\DumpCmsContent\\Proxy',
            $arguments['dumpCmsContent']['instance'] ?? null
        );
    }
}
