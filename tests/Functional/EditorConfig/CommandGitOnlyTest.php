<?php

declare(strict_types = 1);

namespace Armin\EditorconfigCli\Tests\Functional\EditorConfig;

use Armin\EditorconfigCli\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

class CommandGitOnlyTest extends TestCase
{
    public function testGitOnlyWorksWithThisRepo(): void
    {
        $command = new Application();
        $command->setAutoExit(false);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['-d' => getcwd(), '--no-progress' => true, '--git-only' => true], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

        $this->assertSame(0, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertStringContainsString('Get files from git binary', $commandTester->getDisplay());
    }

    public function testGitOnlyWhenTargetHasNoGitRepo(): void
    {
        $command = new Application();
        $command->setAutoExit(false);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['-d' => '/', '--no-progress' => true, '--git-only' => true]);

        $this->assertSame(128, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertStringContainsString('Git binary returned error code 128 with the following output', $commandTester->getDisplay());
        $this->assertStringContainsString('fatal: not a git repository', $commandTester->getDisplay());
    }

    public function testGitOnlyWorksWithSpacesAndAnApostropheInTheWorkingDirectory(): void
    {
        $directory = sys_get_temp_dir() . "/editorconfig-cli's test " . bin2hex(random_bytes(8));
        $originalDirectory = getcwd();
        $this->assertNotFalse($originalDirectory);
        $this->assertTrue(mkdir($directory));

        try {
            (new Process(['git', 'init', '--quiet'], $directory))->mustRun();
            file_put_contents($directory . '/.editorconfig', "root = true\n");
            file_put_contents($directory . '/tracked.md', "# Tracked file\n");
            file_put_contents($directory . '/tracked.txt', "Tracked file\n");
            (new Process(['git', 'add', '--', 'tracked.md', 'tracked.txt'], $directory))->mustRun();
            $options = ['--no-progress' => true, '--git-only' => true];

            $command = new Application();
            $command->setAutoExit(false);
            $commandTester = new CommandTester($command);
            $commandTester->execute(['--dir' => $directory] + $options);
            $this->assertSame(0, $commandTester->getStatusCode(), $commandTester->getDisplay());
            $this->assertStringContainsString('Found 2 files to scan.', $commandTester->getDisplay());

            $this->assertTrue(chdir($directory));
            $command = new Application();
            $command->setAutoExit(false);
            $commandTester = new CommandTester($command);
            $commandTester->execute($options + ['--git-only-cmd' => 'git ls-files -- "*.txt"']);
            $this->assertSame(0, $commandTester->getStatusCode(), $commandTester->getDisplay());
            $this->assertStringContainsString('Found 1 files to scan.', $commandTester->getDisplay());
        } finally {
            chdir($originalDirectory);
            $entries = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($entries as $entry) {
                if ($entry->isDir() && !$entry->isLink()) {
                    rmdir($entry->getPathname());
                } else {
                    unlink($entry->getPathname());
                }
            }
            rmdir($directory);
        }
    }
}
