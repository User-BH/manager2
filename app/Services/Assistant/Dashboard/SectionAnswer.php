<?php

namespace App\Services\Assistant\Dashboard;

use App\Services\Assistant\ToolDescriptor;
use App\Services\Assistant\ToolResult;

/** پاسخِ یک بخشِ داشبورد با توصیفش — توصیف حساس‌بودن (ذخیره نشدن در تاریخچه و ثبتِ ردِ سوپر ادمین) را تعیین می‌کند. */
final class SectionAnswer
{
    public function __construct(public readonly ToolResult $result, public readonly ToolDescriptor $descriptor) {}
}
