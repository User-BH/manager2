{{-- صفحه‌ی ورود/ثبت‌نام (island)؛ متادیتای هر نشانی از `routes/web.php` --}}
@extends('layouts.public')

@section('static')
    @include('public.static.auth')
@endsection

{{-- Preview یک درِ ورود دارد: نام کاربریِ حساب‌های نمونه (۲۰۲۶-۱۰-۲۹، بندِ ۴)؛ سرور هم ورود با شماره را آن‌جا رد می‌کند --}}
@if (\App\Support\Preview::active())
    @push('head')
        <meta name="login-mode" content="username">
    @endpush
@endif
