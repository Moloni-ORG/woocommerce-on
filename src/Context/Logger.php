<?php

namespace MoloniOn\Context;

use MoloniOn\Context;
use MoloniOn\Enums\LogLevel;

final class Logger
{
    /** The context column is a TEXT (65535 bytes) and $wpdb silently refuses to insert anything longer */
    private const MAX_CONTEXT_LENGTH = 65000;

    /**
     * System is unusable.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function emergency($message, array $context = [])
    {
        $this->log(LogLevel::EMERGENCY, $message, $context);
    }

    /**
     * Action must be taken immediately.
     *
     * Example: Entire website down, database unavailable, etc. This should
     * trigger the SMS alerts and wake you up.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function alert($message, array $context = [])
    {
        $this->log(LogLevel::ALERT, $message, $context);
    }

    /**
     * Critical conditions.
     *
     * Example: Application component unavailable, unexpected exception.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function critical($message, array $context = [])
    {
        $this->log(LogLevel::CRITICAL, $message, $context);
    }

    /**
     * Runtime errors that do not require immediate action but should typically
     * be logged and monitored.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function error($message, array $context = [])
    {
        $this->log(LogLevel::ERROR, $message, $context);
    }

    /**
     * Exceptional occurrences that are not errors.
     *
     * Example: Use of deprecated APIs, poor use of an API, undesirable things
     * that are not necessarily wrong.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function warning($message, array $context = [])
    {
        $this->log(LogLevel::WARNING, $message, $context);
    }

    /**
     * Normal but significant events.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function notice($message, array $context = [])
    {
        $this->log(LogLevel::NOTICE, $message, $context);
    }

    /**
     * Interesting events.
     *
     * Example: User logs in, SQL logs.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function info($message, array $context = [])
    {
        $this->log(LogLevel::INFO, $message, $context);
    }

    /**
     * Detailed debug information.
     *
     * @param string  $message
     * @param array $context
     *
     * @return void
     */
    public function debug($message, array $context = [])
    {
        $this->log(LogLevel::DEBUG, $message, $context);
    }

    public function log($level, $message, array $context = []): void
    {
        global $wpdb;

        $tableName = Context::getTableName();

        $wpdb->insert(
            $tableName . '_logs',
            [
                'log_level' => $level,
                'company_id' => Context::$MOLONI_ON_COMPANY_ID ?? 0,
                'message' => $message,
                'context' => $this->encodeContext($context),
                'created_at' => gmdate('Y-m-d H:i:s')
            ]
        );
    }

    private function encodeContext(array $context): string
    {
        $encoded = (string)wp_json_encode($context);

        if (strlen($encoded) <= self::MAX_CONTEXT_LENGTH) {
            return $encoded;
        }

        /** Keep both ends: the API errors come last. Encoding it again can double its size */
        return (string)wp_json_encode([
            'tag' => $context['tag'] ?? '',
            'truncated' => substr($encoded, 0, 15000) . ' [...] ' . substr($encoded, -15000)
        ]);
    }
}
