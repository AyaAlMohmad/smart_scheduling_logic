<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') | رفيق الدراسة</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/styles.css') }}">
</head>
<body class="auth-page">
    <main class="auth-shell">
        <section class="auth-intro">
            <a class="brand" href="{{ route('login') }}"><span>ر</span><b>رفيق الدراسة<small>مخططك الذكي</small></b></a>
            <p class="eyebrow">مساحة التعلم الخاصة بك</p>
            <h1>خططي بذكاء،<br>وتعلّمي بثقة.</h1>
            <p class="auth-description">كل خطوة صغيرة تقرّبك من هدفك. نظّمي مهامك، وازني وقتك، وتابعي تقدمك من مكان واحد.</p>
            <article class="card"><h2>خطة تناسب يومك</h2><p class="muted">جدول ذكي يراعي طاقتك وصعوبة موادك.</p><div class="bar"><i style="width:72%"></i></div></article>
            <div class="auth-benefits"><span>مهام منظمة</span><span>جلسات تركيز</span><span>تقدم مستمر</span></div>
        </section>
        <section class="card auth-card" aria-labelledby="auth-title">
            @yield('content')
        </section>
    </main>
</body>
</html>
