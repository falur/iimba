<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Pdo\Mysql;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env(key: 'DB_CONNECTION', default: 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env(key: 'DB_DATABASE', default: database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env(key: 'DB_FOREIGN_KEYS', default: true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env(key: 'DB_HOST', default: '127.0.0.1'),
            'port' => env(key: 'DB_PORT', default: '3306'),
            'database' => env(key: 'DB_DATABASE', default: 'laravel'),
            'username' => env(key: 'DB_USERNAME', default: 'root'),
            'password' => env(key: 'DB_PASSWORD', default: ''),
            'unix_socket' => env(key: 'DB_SOCKET', default: ''),
            'charset' => env(key: 'DB_CHARSET', default: 'utf8mb4'),
            'collation' => env(key: 'DB_COLLATION', default: 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env(key: 'DB_HOST', default: '127.0.0.1'),
            'port' => env(key: 'DB_PORT', default: '3306'),
            'database' => env(key: 'DB_DATABASE', default: 'laravel'),
            'username' => env(key: 'DB_USERNAME', default: 'root'),
            'password' => env(key: 'DB_PASSWORD', default: ''),
            'unix_socket' => env(key: 'DB_SOCKET', default: ''),
            'charset' => env(key: 'DB_CHARSET', default: 'utf8mb4'),
            'collation' => env(key: 'DB_COLLATION', default: 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env(key: 'DB_HOST', default: '127.0.0.1'),
            'port' => env(key: 'DB_PORT', default: '5432'),
            'database' => env(key: 'DB_DATABASE', default: 'laravel'),
            'username' => env(key: 'DB_USERNAME', default: 'root'),
            'password' => env(key: 'DB_PASSWORD', default: ''),
            'charset' => env(key: 'DB_CHARSET', default: 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env(key: 'DB_SSLMODE', default: 'prefer'),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env(key: 'DB_HOST', default: 'localhost'),
            'port' => env(key: 'DB_PORT', default: '1433'),
            'database' => env(key: 'DB_DATABASE', default: 'laravel'),
            'username' => env(key: 'DB_USERNAME', default: 'root'),
            'password' => env(key: 'DB_PASSWORD', default: ''),
            'charset' => env(key: 'DB_CHARSET', default: 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env(key: 'REDIS_CLIENT', default: 'phpredis'),

        'options' => [
            'cluster' => env(key: 'REDIS_CLUSTER', default: 'redis'),
            'prefix' => env(key: 'REDIS_PREFIX', default: Str::slug((string) env(key: 'APP_NAME', default: 'laravel')).'-database-'),
            'persistent' => env(key: 'REDIS_PERSISTENT', default: false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env(key: 'REDIS_HOST', default: '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env(key: 'REDIS_PORT', default: '6379'),
            'database' => env(key: 'REDIS_DB', default: '0'),
            'max_retries' => env(key: 'REDIS_MAX_RETRIES', default: 3),
            'backoff_algorithm' => env(key: 'REDIS_BACKOFF_ALGORITHM', default: 'decorrelated_jitter'),
            'backoff_base' => env(key: 'REDIS_BACKOFF_BASE', default: 100),
            'backoff_cap' => env(key: 'REDIS_BACKOFF_CAP', default: 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env(key: 'REDIS_HOST', default: '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env(key: 'REDIS_PORT', default: '6379'),
            'database' => env(key: 'REDIS_CACHE_DB', default: '1'),
            'max_retries' => env(key: 'REDIS_MAX_RETRIES', default: 3),
            'backoff_algorithm' => env(key: 'REDIS_BACKOFF_ALGORITHM', default: 'decorrelated_jitter'),
            'backoff_base' => env(key: 'REDIS_BACKOFF_BASE', default: 100),
            'backoff_cap' => env(key: 'REDIS_BACKOFF_CAP', default: 1000),
        ],

    ],

];
