<?php

namespace App\Services\Assistant\Understanding;

use App\Services\Assistant\Dashboard\PageReader;
use App\Services\Assistant\Period;
use Illuminate\Support\Arr;

/**
 * همه‌ی ردیف‌های یک جدول، از همان صفحه‌ای که کاربر می‌بیند (`PageReader`): همه‌ی برگ‌های صفحه‌بندی و همه‌ی ماه‌های بازه، نه فقط
 * صفحه‌ی اول — «چند تا»، «جمع» و «بیشترین» از روی نیمی از ردیف‌ها دروغ است. اگر سقف پر شود `complete` نادرست می‌ماند و پاسخ همان را
 * می‌گوید.
 */
final class Table
{
    private const PAGES = 40;

    /** جدولِ تودرتو: از هر کدام یک خواندن */
    private const PARENTS = 80;

    /** @var array<string, array<string, mixed>|null> خواندنِ تکراری در یک پرسش */
    private array $read = [];

    public bool $complete = true;

    public function __construct(private readonly PageReader $pages) {}

    public function reset(): void
    {
        $this->read = [];
    }

    /** @return list<array<string, mixed>>|null null یعنی این حساب این صفحه را نمی‌بیند */
    public function rows(Dataset $data, ?Period $period): ?array
    {
        $this->complete = true;
        $path = (string) $data->get('get');
        $rows = match ($data->get('window')) {
            'month' => $this->byMonth($data, $path, $period),
            'range' => $this->all($data, $path, ['from' => $period?->periods[0] ?? '', 'to' => $period === null ? '' : Arr::last($period->periods)]),
            'days' => $this->all($data, $path, ['from' => $period?->firstDay() ?? '', 'to' => $period?->lastDay() ?? '']),
            'date' => $this->all($data, $path, ['date' => $period?->firstDay() ?? '']),
            'each' => $this->each($data, $path),
            default => $this->all($data, $path, []),
        };
        if ($rows === null) {
            return null;
        }
        $rows = $this->join($data, $rows);
        // «سود این ماه»: همان ماه‌ها از دفترِ دیگر کنارِ هر ردیف
        if (($against = $data->get('against')) !== null) {
            $other = collect($this->all($data, $against, ['from' => $period?->periods[0] ?? '', 'to' => $period === null ? '' : Arr::last($period->periods)]) ?? [])->keyBy('period');
            $rows = array_map(fn (array $row): array => [...$row, 'other' => $other[$row['period'] ?? '']['total'] ?? 0], $rows);
        }
        foreach ($data->get('compute', []) as $key => [$plus, $minus]) {
            $rows = array_map(fn (array $row): array => [...$row, $key => (float) ($row[$plus] ?? 0) - (float) ($row[$minus] ?? 0)], $rows);
        }
        foreach ($data->get('where', []) as [$key, $check, $value]) {
            $rows = array_values(array_filter($rows, fn (array $row): bool => self::holds($row, $key, $check, $value)));
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $row */
    public static function holds(array $row, string $key, string $check, mixed $value): bool
    {
        $own = data_get($row, $key);

        return match ($check) {
            '=' => $own === $value || (is_scalar($own) && is_scalar($value) && ! is_bool($value) && (string) $own === (string) $value),
            '!=' => ! self::holds($row, $key, '=', $value),
            'in' => in_array($own, (array) $value, true),
            '>' => is_numeric($own) && (float) $own > (float) $value,
            '<=' => is_numeric($own) && (float) $own <= (float) $value,
            'like' => is_string($own) && preg_match('/'.$value.'/u', $own) === 1,
            'empty' => $own === null || $own === '' || $own === [],
            default => $own !== null && $own !== '' && $own !== [],
        };
    }

    /** @return list<array<string, mixed>>|null */
    private function byMonth(Dataset $data, string $path, ?Period $period): ?array
    {
        $rows = null;
        // تازه‌ترین ماه اول
        foreach (array_reverse($period->periods ?? []) as $month) {
            $found = $this->all($data, $path, ['period' => $month]);
            if ($found === null) {
                return null;
            }
            $rows = [...($rows ?? []), ...$found];
        }

        return $rows ?? $this->all($data, $path, []);
    }

    /**
     * جدولی که درونِ هر ردیفِ جدولِ دیگری است: رزروهای هر مشاع.
     *
     * @return list<array<string, mixed>>|null
     */
    private function each(Dataset $data, string $path): ?array
    {
        [$parentPath, $parentList, $name] = $data->get('each');
        $parents = $this->page($parentPath, []);
        if ($parents === null) {
            return null;
        }
        $rows = [];
        $all = array_values((array) data_get($parents, $parentList));
        for ($page = 2; $page <= min((int) data_get($parents, 'meta.lastPage', 1), 6); $page++) {
            $all = [...$all, ...(array) data_get($this->page($parentPath, ['page' => $page]) ?? [], $parentList)];
        }
        $this->complete = count($all) <= self::PARENTS;
        foreach (array_slice($all, 0, self::PARENTS) as $parent) {
            foreach ($this->all($data, str_replace('{id}', (string) $parent['id'], $path), []) ?? [] as $row) {
                $rows[] = [...$row, 'parent' => $parent[$name] ?? null];
            }
        }

        return $rows;
    }

    /**
     * ستونی از جدولِ دیگر کنارِ هر ردیف: ساکنِ واحدِ بدهکار.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function join(Dataset $data, array $rows): array
    {
        $join = $data->get('join');
        if ($join === null || $rows === []) {
            return $rows;
        }
        [$path, $list, $theirs, $mine] = $join;
        $found = [];
        for ($page = 1; $page <= self::PAGES; $page++) {
            $body = $this->page($path, ['page' => $page]);
            foreach ((array) data_get($body ?? [], $list) as $other) {
                foreach (Arr::wrap(data_get($other, $theirs)) as $key) {
                    $found[(string) preg_replace('/\D+/u', '', (string) $key)][] = $other;
                }
            }
            if ($page >= (int) data_get($body ?? [], 'meta.lastPage', 1)) {
                break;
            }
        }

        return array_map(function (array $row) use ($found, $mine): array {
            $people = $found[(string) preg_replace('/\D+/u', '', (string) data_get($row, $mine))] ?? [];
            // مستأجر پیش از مالک: کسی که در واحد است
            usort($people, fn (array $a, array $b): int => strcmp((string) ($b['role'] ?? ''), (string) ($a['role'] ?? '')));

            $named = fn (string $role): ?string => implode('، ', array_column(array_filter($people, fn (array $p): bool => ($p['role'] ?? null) === $role), 'name')) ?: null;

            return [...$row, 'people' => $people, 'owner' => $named('owner'), 'tenant' => $named('tenant'), 'person' => $people[0]['name'] ?? null, 'personPhone' => $people[0]['phone'] ?? null];
        }, $rows);
    }

    /**
     * @param  array<string, string|int>  $query
     * @return list<array<string, mixed>>|null
     */
    private function all(Dataset $data, string $path, array $query): ?array
    {
        [$path, $fixed] = [...explode('?', $path, 2), ''];
        parse_str($fixed, $own);
        $query = array_filter([...$own, ...$query], fn (mixed $v): bool => $v !== '');
        $body = $this->page($path, $query);
        if ($body === null) {
            return null;
        }
        $list = (string) $data->get('list');
        // «.» یعنی خودِ پاسخ یک ردیف است: اشتراک، مشخصاتِ مجتمع
        $rows = $list === '.' ? [$body] : array_values((array) data_get($body, $list));
        $last = (int) (data_get($body, 'meta.lastPage') ?? $body['lastPage'] ?? 1);
        for ($page = 2; $page <= min($last, self::PAGES); $page++) {
            $rows = [...$rows, ...array_values((array) data_get($this->page($path, [...$query, 'page' => $page]) ?? [], $list))];
        }
        $this->complete = $this->complete && $last <= self::PAGES && ! ($body['truncated'] ?? false);

        return array_values(array_filter($rows, is_array(...)));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     */
    private function page(string $path, array $query): ?array
    {
        $key = $path.'?'.http_build_query($query);
        if (! array_key_exists($key, $this->read)) {
            $this->read[$key] = $this->pages->read($path, $query);
        }

        return $this->read[$key];
    }
}
