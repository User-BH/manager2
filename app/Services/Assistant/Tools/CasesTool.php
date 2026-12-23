<?php

namespace App\Services\Assistant\Tools;

use App\Enums\CaseKind;
use App\Enums\IncidentStatus;
use App\Models\Incident;
use App\Services\Assistant\AssistantContext;
use App\Services\Assistant\Question;
use App\Services\Assistant\ToolDescriptor;
use App\Services\Assistant\ToolResult;
use App\Services\Operations\CaseDesk;
use App\Support\Jalali;

/**
 * خسارات، حوادث و شکایات (۱۶/۱۰؛ جای «درخواست‌های خدمات» ِ بازنشسته) — همان `CaseDesk::visible`: مدیر همه‌ی موردهای مجتمع،
 * عضو فقط مالِ خودش و آنچه برایش فرستاده یا منتشر شده. عددِ پاسخ همان است که فهرست نشان می‌دهد.
 */
final class CasesTool extends Tool
{
    protected function describe(): ToolDescriptor
    {
        return new ToolDescriptor(
            id: 'cases',
            title: 'خسارات، حوادث و شکایات',
            dashboards: ['unit', 'manager'],
            source: 'incidents — CaseDesk::visible',
            fields: ['title' => 'string', 'status' => 'enum', 'created_at' => 'datetime'],
            relations: ['unit', 'reporter'],
            filters: ['period', 'باز'],
            operations: ['read', 'aggregate'],
            derivation: 'شمارش به تفکیکِ نوع و وضعیت',
            access: 'همان دیدِ صفحه‌های خسارات و شکایات',
            privacy: 'شرحِ کامل، پیوست و گفت‌وگو برنمی‌گردد — فقط عنوان و وضعیت',
            time: 'زمانِ ثبت',
            limit: 10,
            presentation: 'شمار به تفکیکِ وضعیت و فهرستِ باز‌ها',
            keywords: ['شکایت' => 6, 'شکایات' => 6, 'حادثه' => 6, 'حوادث' => 6, 'خسارت' => 6, 'خسارات' => 6, 'تعمیر' => 4, 'خرابی' => 4],
        );
    }

    public function answer(AssistantContext $context, Question $question): ToolResult
    {
        $complex = $context->complex;
        if ($complex === null) {
            return ToolResult::notFound('موردی ثبت نشده است.', $question->period);
        }

        $facts = [];
        $rows = collect();
        $total = 0;
        $open = 0;
        foreach (CaseKind::cases() as $kind) {
            $visible = app(CaseDesk::class)->visible($kind, $complex, $context->user)
                ->when($question->period, fn ($q, $p) => $q->where('incidents.created_at', '>=', $p->startUtc())->where('incidents.created_at', '<', $p->endUtc()));
            $byStatus = (clone $visible)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
            foreach (IncidentStatus::cases() as $status) {
                $n = (int) ($byStatus[$status->value] ?? 0);
                $total += $n;
                $open += $status === IncidentStatus::Resolved ? 0 : $n;
                if ($n > 0) {
                    $facts[] = ToolResult::fact($kind->title().' '.$status->label(), $this->count($n));
                }
            }
            $rows = $rows->concat((clone $visible)->where('status', '!=', IncidentStatus::Resolved)->latest('id')->limit(10)->get());
        }

        if ($total === 0) {
            return ToolResult::notFound('خسارت، حادثه یا شکایتی ثبت نشده است.', $question->period);
        }

        return ToolResult::found(
            'خسارات، حوادث و شکایات: '.$this->count($total).' مورد، '.$this->count($open).' باز.',
            $facts,
            basis: 'موردهایی که در صفحه‌های «خسارات و حوادث» و «شکایات» می‌بینید',
            period: $question->period,
            columns: ['عنوان', 'وضعیت', 'زمان'],
            rows: $rows->sortByDesc('id')->take(10)->map(fn (Incident $i) => [
                $i->kind->noun().': '.$i->title, $i->status->label(), Jalali::dateTime($i->created_at),
            ])->values()->all(),
            more: $open > 10,
        );
    }
}
