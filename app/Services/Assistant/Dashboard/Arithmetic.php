<?php

namespace App\Services\Assistant\Dashboard;

use App\Support\Digits;
use App\Support\Jalali;

/**
 * «ماشین‌حساب» ِ دستیار: عبارتِ ساده‌ی چهارعمل، درصد و توان، با رقم یا واژه‌ی فارسی. تجزیه‌ی بازگشتی است و هیچ کدی اجرا نمی‌کند.
 */
final class Arithmetic
{
    private const SPOKEN = [
        '/به\s*علاوه(?:\s*ی)?|بعلاوه|\bجمع\s+با\b/u' => '+', '/منها(?:ی|ی\s*ی)?/u' => '-', '/ضرب\s*در|ضربدر|×|\bx\b/u' => '*', '/تقسیم\s*بر|تقسیم|÷/u' => '/',
        '/به\s*توان/u' => '^', '/میلیارد/u' => '*1000000000', '/میلیون/u' => '*1000000', '/هزار/u' => '*1000',
    ];

    /** @var list<string> */
    private array $tokens = [];

    /** @return array{expression: string, value: string}|null null یعنی این پرسش محاسبه نیست */
    public static function solve(string $question): ?array
    {
        $text = ' '.str_replace(['٬', ',', '٫', "\u{200C}"], ['', '', '.', ' '], (string) Digits::toLatin($question)).' ';
        // «۱۰ درصدِ ۲۵۰۰۰۰» و «۱۰٪ ۲۵۰۰۰۰»
        $text = (string) preg_replace('/(\d+(?:\.\d+)?)\s*(?:درصد|٪|%)\s*(?:از\s+)?(?=\d)/u', '$1/100*', $text);
        $text = (string) preg_replace('/(\d+(?:\.\d+)?)\s*(?:درصد|٪|%)/u', '($1/100)', $text);
        $text = (string) preg_replace(array_keys(self::SPOKEN), array_values(self::SPOKEN), $text);
        $text = (string) preg_replace('/(?<!\pL)(?:حاصل|حساب|کن|چند|چنده|چقدر|می|میشه|میشود|شود|است|برابر|با|ی|رو|را|تومان|ریال|محاسبه|لطفا|جواب)(?!\pL)|[=؟?]/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        if ($text === '' || mb_strlen($text) > 120 || preg_match('#^[\d\s.+\-*/^()]+$#', $text) !== 1 || preg_match('#\d\s*\)*\s*[+\-*/^]#', $text) !== 1 || preg_match('/\d\s+\d/', $text) === 1
            || preg_match('#^\s*1[34]\d{2}\s*[/\-]\s*\d{1,2}(\s*[/\-]\s*\d{1,2})?\s*$#', $text) === 1) {
            return null;
        }

        $parser = new self;
        preg_match_all('#\d+(?:\.\d+)?|[+\-*/^()]#', $text, $m);
        $parser->tokens = $m[0];
        $value = $parser->sum();
        if ($value === null || $parser->tokens !== [] || ! is_finite($value) || abs($value) > 1e15) {
            return null;
        }

        return ['expression' => Jalali::digits(strtr(str_replace(' ', '', $text), ['*' => ' × ', '/' => ' ÷ ', '+' => ' + ', '-' => ' − '])), 'value' => Jalali::quantity($value)];
    }

    private function sum(): ?float
    {
        $left = $this->product();
        while ($left !== null && in_array($this->tokens[0] ?? null, ['+', '-'], true)) {
            $operator = array_shift($this->tokens);
            $right = $this->product();
            $left = $right === null ? null : ($operator === '+' ? $left + $right : $left - $right);
        }

        return $left;
    }

    private function product(): ?float
    {
        $left = $this->power();
        while ($left !== null && in_array($this->tokens[0] ?? null, ['*', '/'], true)) {
            $operator = array_shift($this->tokens);
            $right = $this->power();
            $left = $right === null || ($operator === '/' && $right === 0.0) ? null : ($operator === '*' ? $left * $right : $left / $right);
        }

        return $left;
    }

    private function power(): ?float
    {
        $base = $this->atom();
        if ($base !== null && ($this->tokens[0] ?? null) === '^') {
            array_shift($this->tokens);
            $exponent = $this->power();

            return $exponent === null || abs($exponent) > 64 ? null : $base ** $exponent;
        }

        return $base;
    }

    private function atom(): ?float
    {
        $token = array_shift($this->tokens);
        if ($token === '-') {
            $value = $this->atom();

            return $value === null ? null : -$value;
        }
        if ($token === '(') {
            $value = $this->sum();

            return array_shift($this->tokens) === ')' ? $value : null;
        }

        return $token !== null && is_numeric($token) ? (float) $token : null;
    }
}
