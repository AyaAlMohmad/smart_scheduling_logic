@extends('layouts.auth')
@section('title', 'إنشاء حساب')
@section('content')
    <p class="eyebrow">بداية رحلتك نحو الإنجاز</p>
    <h1 id="auth-title">إنشاء حساب جديد</h1>
    <p class="muted">انضمّي إلى رفيق الدراسة وابدئي بتنظيم يومك.</p>
    <form class="auth-form" method="POST" action="{{ route('register') }}">
        @csrf
        <!-- Name -->
        <div class="auth-field">
            <label for="name">الاسم</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name" maxlength="255" aria-describedby="name-error">
            <div id="name-error" class="auth-error">@foreach ($errors->get('name') as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
        <!-- Email Address -->
        <div class="auth-field">
            <label for="email">البريد الإلكتروني</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" dir="ltr" placeholder="you@example.com" aria-describedby="email-error">
            <div id="email-error" class="auth-error">@foreach ($errors->get('email') as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
        <!-- Password -->
        <div class="auth-field">
            <label for="password">كلمة المرور</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" minlength="8" aria-describedby="password-error">
            <div id="password-error" class="auth-error">@foreach ($errors->get('password') as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
        <!-- Confirm Password -->
        <div class="auth-field">
            <label for="password_confirmation">تأكيد كلمة المرور</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" minlength="8" aria-describedby="confirmation-error">
            <div id="confirmation-error" class="auth-error">@foreach ($errors->get('password_confirmation') as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
        <button class="primary auth-submit" type="submit">إنشاء الحساب</button>
    </form>
    <p class="auth-switch">لديك حساب بالفعل؟ <a href="{{ route('login') }}">تسجيل الدخول</a></p>
@endsection
