<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>رفيق الدراسة | مخطط الطالب الذكي</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('assets/styles.css') }}?v={{ filemtime(public_path('assets/styles.css')) }}">
  <script>window.studyPlannerData = {{ Illuminate\Support\Js::from($plannerData) }};</script>
  <script src="{{ asset('assets/time-format.js') }}?v={{ filemtime(public_path('assets/time-format.js')) }}" defer></script>
  <script src="{{ asset('assets/script.js') }}?v={{ filemtime(public_path('assets/script.js')) }}" defer></script>
  <script src="{{ asset('assets/management.js') }}?v={{ filemtime(public_path('assets/management.js')) }}" defer></script>
</head>
<body data-user-id="{{ auth()->id() }}">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="#dashboard"><span>ر</span><b>رفيق الدراسة<small>مخططك الذكي</small></b></a>
    <nav aria-label="التنقل الرئيسي">
      <a class="nav-link active" href="#dashboard">⌂ <span>لوحة التحكم</span></a>
      <a class="nav-link" href="#tasks">✓ <span>المهام والاختبارات</span></a>
      <a class="nav-link" href="#schedule">▦ <span>الجدول الأسبوعي</span></a>
      <a class="nav-link" href="#subjects">▤ <span>المواد الدراسية</span></a>
      <a class="nav-link" href="#progress">◔ <span>التقدم والمراجعة</span></a>
      <a class="nav-link" href="#focus">◷ <span>وضع التركيز</span></a>
      <a class="nav-link" href="#analytics">▥ <span>التحليلات</span></a>
      <a class="nav-link" href="#records">▤ <span>سجل النشاط والطاقة</span></a>
      <a class="nav-link" href="#settings">⚙ <span>إعدادات الحساب</span></a>
    </nav>
    <div class="sidebar-tip">✦ <b>نصيحة اليوم</b><p>الاستمرارية أهم من جلسات الدراسة الطويلة.</p></div>
    <div class="profile"><span>{{ mb_substr(auth()->user()->name, 0, 1) }}</span><div><b>مرحباً، {{ auth()->user()->name }}</b><small id="studyYearLabel">{{ auth()->user()->study_year ?: 'مساحتك الدراسية' }}</small></div>
    <form class="logout-form" method="POST" action="{{ route('logout') }}">@csrf<button class="outline logout-button" type="submit" aria-label="تسجيل الخروج" title="تسجيل الخروج"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H5v14h4M14 8l4 4-4 4M9 12h9"/></svg></button></form></div>
  </aside>
  <main class="main">
    <header class="topbar"><button class="menu" id="menuToggle" aria-label="القائمة">☰</button>
      <div class="crumb">مساحة التعلم <b>/</b> <strong id="pageTitle">لوحة التحكم</strong></div>
      <div class="top-actions"><time id="today"></time><button id="notifyToggle" class="icon-btn" aria-label="الإشعارات">♧ <i></i></button><button class="primary" data-open-task>＋ إضافة مهمة</button></div>
    </header>
    <section class="page active" id="dashboard" data-title="لوحة التحكم">
      <div class="welcome"><div><p class="eyebrow">يوم جديد وفرصة جديدة</p><h1>أهلاً بك، {{ auth()->user()->name }} ✦</h1><p class="muted">خطوة صغيرة اليوم تصنع فرقاً كبيراً في تقدمك.</p></div>
        <div class="energy card"><b>كيف طاقتك اليوم؟</b><p class="muted">سنرتب خطتك بما يناسبك</p>
          <div class="energy-options"><button data-energy="low">☁ منخفض</button><button data-energy="medium">◐ متوسط</button><button data-energy="high">✦ عالي</button></div><small id="energyHint">اختاري مستوى طاقتك اليوم.</small>
        </div>
      </div>
      <div class="stats">
        <article class="card"><small>مهام اليوم</small><strong id="todayCount">0 <em>/ 0</em></strong><span>إنجازات اليوم</span></article>
        <article class="card"><small>ساعات الدراسة</small><strong id="studyHours">0 <em>ساعة</em></strong><span>من هدف 4 ساعات</span></article>
        <article class="card"><small>الاختبارات القادمة</small><strong id="examCount">0</strong><span id="nextExam">لا توجد اختبارات قادمة</span></article>
        <article class="card"><small>إنجاز الخطة</small><strong id="planRate">{{ $progressRate }}%</strong><div class="bar"><i data-progress-bar style="width:{{ $progressRate }}%"></i></div></article>
      </div>
      <div class="columns">
        <article class="card"><h2>ملخص يومك</h2><p class="muted">جلساتك الدراسية لهذا اليوم</p><div id="dailySessions"></div></article>
        <article class="card"><h2>القادم قريباً</h2><div id="upcomingTasks">@forelse ($dueSoon as $task)<div class="line-item"><time>{{ $task->due_date->format('Y-m-d') }}</time><div><b>{{ $task->title }}</b><small>{{ $task->subject->name }}</small></div></div>@empty<p class="muted">لا توجد مهام قريبة.</p>@endforelse</div></article>
      </div>
    </section>
    <section class="page" id="tasks" data-title="المهام والاختبارات">
      <div class="section-head"><div><p class="eyebrow">نظّمي أولوياتك</p><h1>المهام والاختبارات</h1><p class="muted">تابعي واجباتك ومواعيدك من مكان واحد.</p></div><button class="primary" data-open-task>＋ إضافة مهمة</button></div>
      <article class="card"><div class="toolbar"><div class="filters"><button class="filter active" data-filter="all">الكل</button><button class="filter" data-filter="task">مهام</button><button class="filter" data-filter="exam">اختبارات</button><button class="filter" data-filter="done">مكتملة</button></div><input id="search" placeholder="ابحثي عن مهمة..." aria-label="البحث عن مهمة"></div><div id="taskList"></div></article>
    </section>
    <section class="page" id="schedule" data-title="الجدول الأسبوعي">
      <div class="section-head"><div><p class="eyebrow">خططي بذكاء ومرونة</p><h1>الجدول الدراسي الأسبوعي</h1><p class="muted">اختاري أي جلسة لإعادة جدولتها.</p></div><div class="action-group"><button class="primary" id="addSession">إضافة جلسة</button><button class="outline" id="autoSchedule">✦ إعادة ترتيب ذكية</button></div></div>
      <article class="card"><div class="schedule-wrap"><div class="schedule" id="scheduleGrid"></div></div><p class="muted">يمكنك نقل الجلسات إلى يوم ووقت آخر عند حدوث تغيير في خطتك.</p></article>
    </section>
    <section class="page" id="subjects" data-title="المواد الدراسية">
      <div class="section-head"><div><p class="eyebrow">اعرفي أين تذهب طاقتك</p><h1>المواد ومستوى الصعوبة</h1><p class="muted">حددي صعوبة كل مادة لموازنة وقت المذاكرة.</p></div><button class="primary" id="addSubject">＋ إضافة مادة</button></div><div class="subjects" id="subjectsGrid"></div>
    </section>
    <section class="page" id="progress" data-title="التقدم والمراجعة">
      <div class="section-head"><div><p class="eyebrow">كل خطوة محسوبة</p><h1>التقدم والمراجعة المتباعدة</h1><p class="muted">تابعي إنجازك وثبّتي المعلومات بمراجعات قصيرة.</p></div></div>
      <div class="columns"><article class="card"><h2>تقدم الخطة</h2><div class="big-number" id="progressNumber">{{ $progressRate }}%</div><div class="bar"><i data-progress-bar style="width:{{ $progressRate }}%"></i></div><p>المهام المكتملة: <b id="completed">{{ $completedTasks }}</b></p><p>المهام المتبقية: <b id="remaining">{{ $pendingTasks }}</b></p></article><article class="card"><h2>مراجعاتك القادمة</h2><div id="upcomingReviews"></div></article></div>
    </section>
    <section class="page" id="focus" data-title="وضع التركيز">
      <div class="section-head"><div><p class="eyebrow">وقت هادئ، إنجاز أكبر</p><h1>وضع التركيز</h1><p class="muted">جلسة واحدة في كل مرة.</p></div></div>
      <div class="columns"><article class="card timer-card"><span id="timerMode">وقت العمل</span><div class="timer" id="timer">25:00</div><p class="muted" id="timerCaption">ركزي على المهمة الحالية</p><div class="timer-buttons"><button class="primary" id="timerToggle">ابدئي التركيز ▶</button><button class="outline" id="timerReset">إعادة ضبط ↺</button></div><div class="timer-settings"><label>العمل <select id="workDuration"><option>25</option><option>30</option><option>45</option><option>50</option></select> دقيقة</label><label>الاستراحة <select id="breakDuration"><option>5</option><option>10</option><option>15</option></select> دقيقة</label></div></article>
        <article class="card"><h2>المهمة المختارة</h2><h3 id="focusTask">لا توجد مهام معلقة</h3><p class="muted" id="focusSubject"></p><p class="tip">اقتراح ذكي: <span id="focusAdvice">ابدئي بمراجعة قصيرة ثم انتقلي للمسائل الأصعب.</span></p><button class="outline" id="changeFocus">تغيير المهمة</button></article></div>
    </section>
    <section class="page" id="analytics" data-title="التحليلات">
      <div class="section-head"><div><p class="eyebrow">راقبي تطورك</p><h1>التحليلات والإحصائيات</h1><p class="muted">نظرة عامة على نشاطك الدراسي.</p></div><select id="period"><option value="week">هذا الأسبوع</option><option value="month">هذا الشهر</option></select></div>
      <div class="stats"><article class="card"><small>معدل الإنجاز</small><strong id="analyticsRate">0%</strong><span>من إجمالي المهام</span></article><article class="card"><small>ساعات الدراسة</small><strong id="analyticsHours">0</strong><span id="analyticsPeriod">هذا الأسبوع</span></article><article class="card"><small>مادة تحتاج تركيزاً</small><strong id="needsFocus">—</strong><span>حسب المهام المتبقية وصعوبة المادة</span></article></div>
      <article class="card"><h2>ساعات الدراسة خلال الفترة</h2><canvas id="studyChart" height="210" aria-label="رسم بياني لساعات الدراسة"></canvas></article>
    </section>
    @include('components.planner-management')
    <footer>رفيق الدراسة © 2026 <span>خططي بذكاء، وتعلّمي بثقة ✦</span></footer>
  </main>
  <aside class="notifications" id="notifications"><button class="close" id="closeNotifications" aria-label="إغلاق">×</button><h2>الإشعارات</h2><p class="muted" id="notificationConnection" role="status"></p><div id="notificationList"></div><button class="outline" id="loadMoreNotices" hidden>تحميل المزيد</button><button class="outline" id="markRead">تحديد الكل كمقروء</button></aside><div class="shade" id="shade"></div>
  <dialog id="taskDialog"><form id="taskForm"><h2 id="taskDialogTitle">إضافة مهمة</h2><input id="taskTitle" required maxlength="255" placeholder="عنوان المهمة" aria-label="عنوان المهمة"><div class="form-row"><select id="taskType" aria-label="نوع المهمة"><option value="task">مهمة</option><option value="exam">اختبار</option></select><select id="taskSubject" required aria-label="المادة"></select></div><div class="form-row"><input id="taskDate" type="datetime-local" required aria-label="موعد المهمة"><select id="taskPriority" aria-label="الأولوية"><option value="high">أولوية عالية</option><option value="medium">متوسطة</option><option value="low">منخفضة</option></select></div><textarea id="taskDescription" placeholder="وصف المهمة" aria-label="وصف المهمة" rows="3"></textarea><div class="modal-actions"><button type="button" class="outline danger" id="deleteTask" hidden>حذف المهمة</button><button type="button" class="outline" id="cancelTask">إلغاء</button><button class="primary">حفظ</button></div></form></dialog>
  <dialog id="subjectDialog"><form id="subjectForm"><h2 id="subjectDialogTitle">إضافة مادة</h2><input id="subjectName" required maxlength="255" placeholder="اسم المادة" aria-label="اسم المادة"><select id="subjectDifficulty" aria-label="الصعوبة"><option value="easy">سهل</option><option value="medium">متوسط</option><option value="hard">صعب</option></select><div class="form-row"><div class="subject-color-field"><label for="subjectColor">اللون (اختياري)</label><input id="subjectColor" type="color" value="#7165d8" aria-describedby="subjectColorHint"><button type="button" class="text-action" id="resetSubjectColor">استخدام اللون الافتراضي</button><small id="subjectColorHint" class="muted">لون الموقع الافتراضي</small></div><label>الأولوية <select id="subjectPriority"><option value="high">عالية</option><option value="medium" selected>متوسطة</option><option value="low">منخفضة</option></select></label></div><div class="modal-actions"><button type="button" class="outline danger" id="deleteSubject" hidden>حذف المادة</button><button type="button" class="outline" id="cancelSubject">إلغاء</button><button class="primary" id="subjectSubmit">إضافة</button></div></form></dialog>
  <dialog id="rescheduleDialog"><form id="rescheduleForm"><h2>إعادة جدولة الجلسة</h2><p id="sessionName" class="muted"></p><input type="hidden" id="sessionId"><select id="sessionDay" aria-label="اليوم"></select><select id="sessionTime" aria-label="الوقت"><option value="09:00">9:00 AM</option><option value="11:00">11:00 AM</option><option value="13:00">1:00 PM</option><option value="15:00">3:00 PM</option></select><div class="modal-actions"><button type="button" class="outline" id="cancelReschedule">إلغاء</button><button class="primary">حفظ التغيير</button></div></form></dialog>
  <dialog id="availabilityDialog"><form id="availabilityForm"><h2>أوقات التفرغ للدراسة</h2><p class="muted">حددي الأيام والوقت المتاح لإنشاء جدولك الذكي.</p><label for="availableDay">اليوم</label><select id="availableDay" multiple required aria-label="أيام الدراسة"><option value="0" selected>الأحد</option><option value="1">الإثنين</option><option value="2">الثلاثاء</option><option value="3">الأربعاء</option><option value="4">الخميس</option><option value="5">الجمعة</option><option value="6">السبت</option></select><div class="form-row"><label>من <input type="time" id="availableStart" value="09:00" required></label><label>إلى <input type="time" id="availableEnd" value="13:00" required></label></div><p class="muted">يتكرر الوقت المحدد أسبوعياً. يمكنك اختيار أكثر من يوم.</p><div class="modal-actions"><button type="button" class="outline" id="cancelAvailability">إلغاء</button><button class="primary">حفظ ومتابعة</button></div></form></dialog>
  <div id="toast" role="status"></div>
    {{--
        Available data for the frontend developer:
        $completedTasks, $pendingTasks, $progressRate, $overdueCount,
        $dueSoon (Collection<AssignmentExam>), $weeklySessions (grouped by date),
        $energyWeek (keyed by date), $focusMinutesWeek, $unreadNotifications,
        $charts (labels, completed_per_day, energy_per_day, subject_distribution),
        $weekStart, $weekEnd
    --}}
    {{-- Chart-ready data exposed to JS --}}
</body>
</html>
