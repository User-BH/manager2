<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: vazirmatn, sans-serif; font-size: 11pt; }
        h1 { font-size: 16pt; margin: 0 0 4pt; }
        p { color: #555; margin: 0 0 10pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.5pt solid #bbb; padding: 4pt 6pt; text-align: right; }
        th { background: #f1f1f1; }
    </style>
</head>
<body>
    <h1>گزارش پلتفرم ساکنا</h1>
    <p>بازه: {{ $data['rangeLabel'] }} · زمان تولید: {{ $data['generatedAt'] }} · داده‌ی آزمایشی شمرده نشده است.</p>
    <table>
        <thead><tr><th>شاخص</th><th>مقدار</th><th>تعریف</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr><td>{{ $row[0] }}</td><td>{{ is_numeric($row[1]) ? number_format((float) $row[1]) : $row[1] }}</td><td>{{ $row[2] }}</td></tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
