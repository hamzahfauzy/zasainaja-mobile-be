<?php

namespace App\Core;

class Logger
{
    private static string $logPath = __DIR__ . '/../../storage/logs';
    private static string $filePrefix = 'app';

    private const LEVELS = [
        'DEBUG'    => 100,
        'INFO'     => 200,
        'WARNING'  => 300,
        'ERROR'    => 400,
        'CRITICAL' => 500,
    ];

    private static string $minimumLevel = 'DEBUG';

    /**
     * Configure logger
     */
    public static function configure(array $config = []): void
    {
        self::$logPath = $config['path'] ?? self::$logPath;
        self::$filePrefix = $config['prefix'] ?? self::$filePrefix;
        self::$minimumLevel = strtoupper(
            $config['level'] ?? self::$minimumLevel
        );

        if (!isset(self::LEVELS[self::$minimumLevel])) {
            self::$minimumLevel = 'DEBUG';
        }
    }

    public static function debug(string $message, array $context = []): void
    {
        self::write('DEBUG', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    public static function critical(string $message, array $context = []): void
    {
        self::write('CRITICAL', $message, $context);
    }

    /**
     * Log exception
     */
    public static function exception(\Throwable $e, array $context = []): void
    {
        self::write('ERROR', $e->getMessage(), array_merge($context, [
            'exception' => get_class($e),
            'file'      => $e->getFile(),
            'line'      => $e->getLine(),
            'trace'     => $e->getTraceAsString(),
        ]));
    }

    /**
     * Write log
     */
    private static function write(
        string $level,
        string $message,
        array $context = []
    ): void {
        if (!isset(self::LEVELS[$level])) {
            return;
        }

        if (self::LEVELS[$level] < self::LEVELS[self::$minimumLevel]) {
            return;
        }

        try {
            if (!is_dir(self::$logPath)) {
                if (!mkdir(self::$logPath, 0750, true) && !is_dir(self::$logPath)) {
                    error_log('Logger: Failed to create log directory.');
                    return;
                }
            }

            $date = date('Y-m-d');

            $file = rtrim(self::$logPath, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR
                . self::$filePrefix . '-' . $date . '.log';

            $timestamp = date('Y-m-d H:i:s');

            $contextJson = !empty($context)
                ? json_encode(
                    $context,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                )
                : '';

            if ($contextJson === false) {
                $contextJson = '[CONTEXT_ENCODING_FAILED]';
            }

            $log = sprintf(
                "[%s] [%s] %s %s%s",
                $timestamp,
                $level,
                $message,
                $contextJson,
                PHP_EOL
            );

            file_put_contents(
                $file,
                $log,
                FILE_APPEND | LOCK_EX
            );

        } catch (\Throwable $e) {
            error_log('Logger failure: ' . $e->getMessage());
        }
    }
}
