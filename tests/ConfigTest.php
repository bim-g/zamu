<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use Wepesi\Zamu\Config;

final class ConfigTest extends TestCase
{
    private string|false $previousEnv = false;
    private string|false $previousProject = false;
    private string $previousCwd = '';

    protected function setUp(): void
    {
        $this->previousEnv = getenv('ZAMU_DATABASE');
        putenv('ZAMU_DATABASE');
        $this->previousProject = getenv('ZAMU_PROJECT');
        putenv('ZAMU_PROJECT');
        $this->previousCwd = (string)getcwd();
    }

    protected function tearDown(): void
    {
        $this->previousEnv === false ? putenv('ZAMU_DATABASE') : putenv('ZAMU_DATABASE=' . $this->previousEnv);
        $this->previousProject === false ? putenv('ZAMU_PROJECT') : putenv('ZAMU_PROJECT=' . $this->previousProject);
        chdir($this->previousCwd);
    }

    private static function root(string $relative): string
    {
        return Config::packageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    public function testTheProjectIsTheFolderThatHoldsVendor(): void
    {
        self::assertSame('shop', Config::projectName([], '/home/me/shop/vendor/wepesi/zamu'));
        self::assertSame('shop', Config::projectName([], 'C:\\www\\shop\\vendor\\wepesi\\zamu\\'));
    }

    public function testOutsideVendorTheProjectIsTheZamuFolder(): void
    {
        self::assertSame('zamu', Config::projectName([], '/home/me/zamu'));
    }

    public function testTheProjectNameCanBeSet(): void
    {
        $root = '/home/me/shop/vendor/wepesi/zamu';
        self::assertSame('Shop API', Config::projectName(['project' => ' Shop API '], $root));

        putenv('ZAMU_PROJECT=from-env');
        self::assertSame('from-env', Config::projectName(['project' => 'Shop API'], $root));
    }

    public function testPathsAreShownFromTheProjectFolder(): void
    {
        $package = '/home/me/shop/vendor/wepesi/zamu';
        self::assertSame('/home/me/shop', Config::projectRoot($package));
        self::assertSame('vendor/wepesi/zamu/data/traces.sqlite', Config::displayPath($package . '/data/traces.sqlite', $package));
        self::assertSame('var/zamu/traces.sqlite', Config::displayPath('/home/me/shop/var/zamu/traces.sqlite', $package));
        // Outside the project: the full path, as a relative one would be wrong
        self::assertSame('/tmp/traces.sqlite', Config::displayPath('/tmp/traces.sqlite', $package));
        // Zamu run from its own folder: the package is the project
        self::assertSame('data/traces.sqlite', Config::displayPath('/code/zamu/data/traces.sqlite', '/code/zamu'));
    }

    public function testWindowsPathsAreShownWithForwardSlashes(): void
    {
        $package = 'C:\\Projects\\shop\\vendor\\wepesi\\zamu';
        self::assertSame('C:/Projects/shop', Config::projectRoot($package));
        self::assertSame('vendor/wepesi/zamu/data/traces.sqlite', Config::displayPath($package . '\\data\\traces.sqlite', $package));
    }

    public function testTheCleanupKeepsThirtyDaysUnlessConfigured(): void
    {
        self::assertSame(30, Config::retentionDays([]));
        self::assertSame(7, Config::retentionDays(['database' => ['retention_days' => 7]]));
        self::assertSame(14, Config::retentionDays(['database' => ['retention_days' => '14']]));
        self::assertSame(30, Config::retentionDays(['database' => ['retention_days' => 0]]));
        self::assertSame(30, Config::retentionDays(['database' => ['retention_days' => 'soon']]));
    }

    public function testTheDefaultIsDataTracesSqliteInThePackage(): void
    {
        self::assertSame(self::root('data/traces.sqlite'), Config::databasePath([]));
    }

    public function testARelativeConfigPathIsRelativeToThePackageNotTheWorkingDirectory(): void
    {
        $config = ['database' => ['path' => './data/traces.sqlite']];
        $fromRoot = Config::databasePath($config);

        chdir(sys_get_temp_dir());

        self::assertSame(self::root('data/traces.sqlite'), $fromRoot);
        self::assertSame($fromRoot, Config::databasePath($config));
    }

    public function testTheEnvironmentVariableWinsOverTheConfig(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zamu-env.sqlite';
        putenv('ZAMU_DATABASE=' . $path);

        self::assertSame($path, Config::databasePath(['database' => ['path' => 'data/other.sqlite']]));
    }

    public function testAnExplicitPathWinsOverEverything(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zamu-explicit.sqlite';
        putenv('ZAMU_DATABASE=' . sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zamu-env.sqlite');

        self::assertSame($path, Config::databasePath([], $path));
    }

    public function testTheDatabaseDirectoryIsCreated(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zamu-config-test-' . bin2hex(random_bytes(4));

        try {
            Config::databasePath([], $directory . DIRECTORY_SEPARATOR . 'traces.sqlite');
            self::assertDirectoryExists($directory);
        } finally {
            @rmdir($directory);
        }
    }

    public function testLoadReadsTheShippedConfigAndToleratesAMissingFile(): void
    {
        self::assertSame('data/traces.sqlite', Config::load()['database']['path']);
        self::assertSame([], Config::load(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'no-such-zamu-config.json'));
    }
}
