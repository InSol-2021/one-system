<?php

namespace Tests\Unit;

use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class LogFormatTest extends TestCase
{
    /** An error message can repeat what a visitor typed, for example in a failed query. */
    #[TestWith(['daily'])]
    #[TestWith(['single'])]
    #[TestWith(['stderr'])]
    public function test_a_value_cannot_pretend_to_be_an_entry_of_its_own(string $channel): void
    {
        $value = "jane\n[2026-12-23 10:00:00] production.INFO: forged\r[2026-12-23 10:00:00] production.INFO: forged\e[2J";
        $formatter = Log::channel($channel)->getLogger()->getHandlers()[0]->getFormatter();

        $text = $formatter->format(new LogRecord(new DateTimeImmutable(), 'production', Level::Error, "No user {$value}", [
            'name' => $value,
            'exception' => new RuntimeException("No user {$value}"),
        ]));

        $this->assertStringStartsWith('[', $text);
        $this->assertStringEndsWith("\n", $text);
        $this->assertStringContainsString('LogFormatTest', $text);
        // Continued lines are indented, and nothing can move the cursor of a terminal.
        $this->assertSame([], preg_grep('/^(?! )/', array_slice(explode("\n", rtrim($text)), 1)));
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x08\x0B-\x1F\x7F]/', $text);
    }
}
