@extends('layouts.auth')
@section('title', 'تسجيل الدخول')
@section('content')
    <p class="eyebrow">يوم جديد وفرصة جديدة</p>
    <h1 id="auth-title">أهلاً بعودتك</h1>
    <p class="muted">سجّلي الدخول لمتابعة خطتك الدراسية.</p>
    <!-- Session Status -->
    @if (session('status'))
        <p class="auth-status" role="status">{{ session('status') }}</p>
    @endif
    <form class="auth-form" method="POST" action="{{ route('login') }}">
        @csrf
        <!-- Email Address -->
        <div class="auth-field">
            <label for="email">البريد الإلكتروني</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr" placeholder="you@example.com" aria-describedby="email-error">
            <div id="email-error" class="auth-error">@foreach ($errors->get('email') as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
        <!-- Password -->
        <div class="auth-field">
            <label for="password">كلمة المرور</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" aria-describedby="password-error">
            <div id="password-error" class="auth-error">@foreach ($errors->get('password') as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
        <!-- Remember Me -->
        <div class="auth-options">
            <label><input id="remember_me" type="checkbox" name="remember" @checked(old('remember'))> تذكرني</label>
            <a href="{{ route('password.request') }}">نسيت كلمة المرور؟</a>
        </div>
        <button class="primary auth-submit" type="submit">تسجيل الدخول</button>
    </form>
    <p class="auth-switch">ليس لديك حساب؟ <a href="{{ route('register') }}">إنشاء حساب جديد</a></p>
@endsection
