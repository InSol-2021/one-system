<?php

namespace App\Support;

use Monolog\Formatter\LineFormatter;
use Monolog\LogRecord;

/**
 * Laravel's format, with all lines after the first indented. An error message
 * can repeat what a visitor typed; a line break in it must not look like the
 * start of another entry.
 */
class LogFormatter extends LineFormatter
{
    public function __construct()
    {
        parent::__construct(null, 'Y-m-d H:i:s', true, true, true);
    }

    public function format(LogRecord $record): string
    {
        $text = rtrim(parent::format($record), "\n");

        return preg_replace(['/\r?\n/', '/[\x00-\x08\x0B-\x1F\x7F]/'], ["\n    ", '?'], $text) . "\n";
    }
}
