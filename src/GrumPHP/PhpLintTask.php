<?php

declare(strict_types=1);

namespace PLUS\GrumPHPConfig\GrumPHP;

use SplFileInfo;
use Composer\InstalledVersions;
use GrumPHP\Process\InputWritingProcessRunner;
use GrumPHP\Runner\TaskResult;
use GrumPHP\Runner\TaskResultInterface;
use GrumPHP\Task\Context\ContextInterface;
use GrumPHP\Task\PhpLint;
use OutOfBoundsException;
use Symfony\Component\Process\Process;

/**
 * The task "phplint" of GrumPHP, but php-parallel-lint runs in its own installation directory.
 *
 * php-parallel-lint loads every autoload.php it finds, also "<working directory>/../../autoload.php". GrumPHP starts it
 * in the project. If the project is a package that lies in the vendor directory of another project (e.g. a git clone
 * of an extension in vendor/<vendor>/<package> of a TYPO3 project, with its own vendor directory for the tools), this
 * is the autoload.php of the other project: two TYPO3 class alias loaders ("Cannot set the alias loader, as it is
 * already registered!") or the platform check of the other project (another PHP version) stop it.
 *
 * In its installation directory it finds only the autoload.php of its own vendor directory. The files and the
 * excluded paths get absolute paths. If php-parallel-lint is not installed by Composer (e.g. as a phar), the task
 * runs it like GrumPHP.
 */
final class PhpLintTask extends PhpLint
{
    public function run(ContextInterface $context): TaskResultInterface
    {
        $config = $this->getConfig()->getOptions();

        $files = $context
            ->getFiles()
            ->notPaths($config['ignore_patterns'])
            ->extensions($config['triggered_by']);

        if ($files->isEmpty()) {
            return TaskResult::createSkipped($this, $context);
        }

        $projectDirectory = (string)getcwd();
        $workingDirectory = self::getInstallationDirectory();
        $absolute = static fn(string $path): string => $workingDirectory === null || self::isAbsolute($path)
            ? $path
            : $projectDirectory . DIRECTORY_SEPARATOR . $path;

        $arguments = $this->processBuilder->createArgumentsForCommand('parallel-lint', $absolute);
        $arguments->add('--no-colors');
        $arguments->addOptionalArgumentWithSeparatedValue('-p', $config['php_executable']);
        $arguments->addOptionalArgumentWithSeparatedValue('-j', $config['jobs']);
        $arguments->addOptionalArgument('--short', $config['short_open_tag']);
        $arguments->addArgumentArrayWithSeparatedValue('--exclude', array_map($absolute, $config['exclude']));
        $arguments->add('--stdin');

        $process = InputWritingProcessRunner::run(
            function () use ($arguments, $workingDirectory): Process {
                $process = $this->processBuilder->buildProcess($arguments);
                if ($workingDirectory !== null) {
                    $process->setWorkingDirectory($workingDirectory);
                }

                return $process;
            },
            static function () use ($files, $absolute) {
                $paths = array_map(static fn(SplFileInfo $file): string => $absolute((string)$file), $files->toArray());
                yield implode(PHP_EOL, $paths);
            }
        );

        if (!$process->isSuccessful()) {
            return TaskResult::createFailed($this, $context, $this->formatter->format($process));
        }

        return TaskResult::createPassed($this, $context);
    }

    private static function isAbsolute(string $path): bool
    {
        // "/…", "C:\…", "C:/…" or "\\server\…"
        return preg_match('#^(?:/|[A-Za-z]:[\\\\/]|\\\\\\\\)#', $path) === 1;
    }

    /**
     * The directory of the package php-parallel-lint/php-parallel-lint, null if Composer did not install it.
     */
    private static function getInstallationDirectory(): ?string
    {
        try {
            $path = InstalledVersions::getInstallPath('php-parallel-lint/php-parallel-lint');
        } catch (OutOfBoundsException) {
            return null;
        }

        $path = $path === null ? false : realpath($path);
        return $path === false || !is_dir($path) ? null : $path;
    }
}
