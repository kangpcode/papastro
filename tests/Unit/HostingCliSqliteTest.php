<?php
/**
 * ------------------------------------------------------------------
 *  Papastro Framework v5.1.0
 *  Hybrid PHP + Astro-style Modular Monolith Framework
 *
 *  @author     kangpcode (Dhafa Nazula Permadi)
 *  @copyright  Copyright (c) kangpcode
 *  @license    Free to use & modify, watermark must remain in source
 * ------------------------------------------------------------------
 */

declare(strict_types=1);

namespace Tests\Unit;

use Papastro\Console\Kernel;
use Papastro\Foundation\Application;
use Papastro\Http\Request;
use Papastro\ORM\Connection;
use Papastro\ORM\Migrator;
use Tests\TestCase;

class HostingCliSqliteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();
    }

    public function testDefaultDatabaseConnectionIsSqlite(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $sqliteCfg = config('database.connections.sqlite');
        $this->assertIsArray($sqliteCfg);
        $this->assertSame('sqlite', $sqliteCfg['driver']);
        $this->assertArrayHasKey('journal_mode', $sqliteCfg);
        $this->assertArrayHasKey('busy_timeout', $sqliteCfg);
    }

    public function testSqliteAutoCreatesDatabaseAndRunsMigratorCleanly(): void
    {
        $tmpDir = sys_get_temp_dir() . '/papastro_sqlite_test_' . bin2hex(random_bytes(4));
        $dbPath = $tmpDir . '/nested/test.sqlite';

        try {
            $conn = new Connection([
                'driver'       => 'sqlite',
                'database'     => $dbPath,
                'journal_mode' => 'DELETE',
                'busy_timeout' => 3000,
            ]);

            $pdo = $conn->getPdo();
            $this->assertFileExists($dbPath);
            $mode = strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn());
            $this->assertContains($mode, ['delete', 'wal']);

            $migrator = new Migrator($conn, $this->app->databasePath('migrations'));
            $ran = $migrator->run();
            $this->assertNotEmpty($ran);
            $this->assertEmpty($migrator->run()); // Idempotent second run
        } finally {
            $this->removeDir($tmpDir);
        }
    }

    public function testRequestNormalizesCpanelAndAaPanelSubdirectoriesAndFallback(): void
    {
        // 1. Standard DocumentRoot = public/
        $this->assertSame('/users/10', Request::normalizePath('/users/10', ['SCRIPT_NAME' => '/index.php']));

        // 2. cPanel root .htaccess rewrite (/public/index.php behind root domain)
        $this->assertSame('/blog/hello', Request::normalizePath('/blog/hello', ['SCRIPT_NAME' => '/public/index.php']));

        // 3. Subdirectory install (/myapp/posts -> /posts)
        $this->assertSame('/posts', Request::normalizePath('/myapp/posts', ['SCRIPT_NAME' => '/myapp/public/index.php']));
        $this->assertSame('/', Request::normalizePath('/myapp', ['SCRIPT_NAME' => '/myapp/public/index.php']));

        // 4. Shared hosting without mod_rewrite (/index.php/api/health -> /api/health)
        $this->assertSame('/api/health', Request::normalizePath('/index.php/api/health', ['SCRIPT_NAME' => '/index.php']));
        $this->assertSame('/', Request::normalizePath('/index.php', ['SCRIPT_NAME' => '/index.php']));
    }

    public function testCpanelAndAaPanelHostingFilesExist(): void
    {
        $base = $this->app->basePath();

        $this->assertFileExists($base . '/.htaccess');
        $this->assertFileExists($base . '/public/.htaccess');
        $this->assertFileExists($base . '/database/.htaccess');
        $this->assertFileExists($base . '/storage/.htaccess');
        $this->assertFileExists($base . '/deploy/aapanel-nginx.conf');
        $this->assertFileExists($base . '/bin/papastro-cli');
        $this->assertFileExists($base . '/papastro-cli');

        $indexPhp = file_get_contents($base . '/public/index.php');
        $this->assertStringContainsString('open_basedir', (string) $indexPhp);
    }

    public function testConsoleCommandsAboutDoctorAndSqliteWork(): void
    {
        $kernel = new Kernel($this->app);

        ob_start();
        $codeAbout = $kernel->handle(['papastro', 'about']);
        $aboutOutput = (string) ob_get_clean();

        $this->assertSame(0, $codeAbout);
        $this->assertStringContainsString(Application::VERSION, $aboutOutput);
        $this->assertStringContainsString('sqlite', strtolower($aboutOutput));

        ob_start();
        $codeDoctor = $kernel->handle(['papastro', 'doctor']);
        $doctorOutput = (string) ob_get_clean();

        $this->assertSame(0, $codeDoctor);
        $this->assertStringContainsString('Default SQLite Engine', $doctorOutput);
        $this->assertStringContainsString('cPanel Root .htaccess', $doctorOutput);
        $this->assertStringContainsString('aaPanel Nginx Rules', $doctorOutput);

        ob_start();
        $codeSqlite = $kernel->handle(['papastro', 'db:sqlite', '--path=:memory:']);
        $sqliteOutput = (string) ob_get_clean();

        $this->assertSame(0, $codeSqlite);
        $this->assertStringContainsString('Papastro Default SQLite Database Status', $sqliteOutput);
    }

    public function testPapastroCliNewScaffoldsCpanelAaPanelAndSqliteProject(): void
    {
        if (!defined('PAPASTRO_CLI_EMBEDDED')) {
            define('PAPASTRO_CLI_EMBEDDED', true);
        }
        require_once $this->app->basePath('bin/papastro-cli');

        $targetDir = sys_get_temp_dir() . '/papastro_new_app_' . bin2hex(random_bytes(4));

        try {
            $cli = new \PapastroStandaloneCli($this->app->basePath());

            ob_start();
            $exitCode = $cli->commandNew([
                $targetDir,
                '--from-local',
                '--offline',
                '--no-migrate',
                '--no-interaction',
                '--cpanel',
                '--sqlite',
                '--mode=full',
            ]);
            $output = (string) ob_get_clean();

            $this->assertSame(0, $exitCode, "CLI new output:\n" . $output);
            $this->assertFileExists($targetDir . '/.env');
            $this->assertFileExists($targetDir . '/papastro.php');
            $this->assertFileExists($targetDir . '/public/.htaccess');
            $this->assertFileExists($targetDir . '/.htaccess');
            $this->assertFileExists($targetDir . '/database/.htaccess');
            $this->assertFileExists($targetDir . '/database/database.sqlite');
            $this->assertFileExists($targetDir . '/deploy/aapanel-nginx.conf');

            $env = (string) file_get_contents($targetDir . '/.env');
            $this->assertStringContainsString('DB_CONNECTION=sqlite', $env);
            $this->assertStringContainsString('DB_DATABASE=database/database.sqlite', $env);
            $this->assertMatchesRegularExpression('/APP_KEY=base64:[A-Za-z0-9+\/=]+/', $env);
        } finally {
            $this->removeDir($targetDir);
        }
    }

    protected function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
