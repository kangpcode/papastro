<?php
/**
 * ------------------------------------------------------------------
 *  Papastro Framework
 *  Hybrid PHP + Astro-style Modular Monolith Framework
 *
 *  @author     kangpcode (Dhafa Nazula Permadi)
 *  @copyright  Copyright (c) kangpcode
 *  @license    Free to use & modify, watermark must remain in source
 * ------------------------------------------------------------------
 */

declare(strict_types=1);

use Papastro\ORM\Connection;

class DatabaseSeeder
{
    public function __construct(
        protected Connection $connection
    ) {
    }

    /**
     * Seed the application's SQLite or SQL database.
     */
    public function run(): void
    {
        // Example: seed initial data safely with SQLite-compatible queries
        // $this->connection->table('users')->insert([...]);
    }
}
