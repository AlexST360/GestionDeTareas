<?php
// ============================================================
// TestRunner — Sistema Fuentes Bros
// Corredor de tests simple sin dependencias externas
// ============================================================

class TestRunner
{
    private string $suite;
    private array  $results = [];
    private int    $passed  = 0;
    private int    $failed  = 0;

    public function __construct(string $suite)
    {
        $this->suite = $suite;
    }

    public function assert(bool $condition, string $name): void
    {
        if ($condition) {
            $this->passed++;
            $this->results[] = ['pass', $name, null];
        } else {
            $this->failed++;
            $this->results[] = ['fail', $name, null];
        }
    }

    public function assertEqual(mixed $expected, mixed $actual, string $name): void
    {
        $ok = $expected === $actual;
        if ($ok) {
            $this->passed++;
            $this->results[] = ['pass', $name, null];
        } else {
            $this->failed++;
            $detail = "esperado: " . var_export($expected, true) . " | obtenido: " . var_export($actual, true);
            $this->results[] = ['fail', $name, $detail];
        }
    }

    public function assertContains(mixed $needle, array $haystack, string $name): void
    {
        $this->assert(in_array($needle, $haystack, true), $name);
    }

    public function getSuite(): string  { return $this->suite; }
    public function getPassed(): int    { return $this->passed; }
    public function getFailed(): int    { return $this->failed; }
    public function getResults(): array { return $this->results; }
    public function getTotal(): int     { return $this->passed + $this->failed; }
}
