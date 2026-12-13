const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { runInNewContext } = require('node:vm');

const script = readFileSync(resolve(__dirname, '../../public/assets/time-format.js'), 'utf8') + '\n' + readFileSync(resolve(__dirname, '../../public/assets/script.js'), 'utf8');

function page({ storage = new Map(), clock = { now: 1000000 }, userId = '1', requests = [], sessions = [['1', 'Math', 'Project', 'الأحد', '09:00', '2026-12-07', '11:00', '/sessions/1', 'scheduled', '2', 'Project', '/sessions/1', '/sessions/1/reschedule', 0]], subjects = [{ id: '2', name: 'Math', difficulty: 'hard', progress: 0 }], management = false,
    tasks = [{ id: '10', subjectId: '2', subject: 'Math', title: 'Homework', done: false, type: 'task', date: '2026-12-08', dueAt: '2026-12-08T17:00' }],
    weekDates = {} } = {}) {
  const elements = new Map();
  const documentEvents = new Map();
  const intervals = new Map();
  let sequence = 0;
  const element = (selector) => {
    if (!elements.has(selector)) elements.set(selector, {
      value: ({ '#workDuration': '25', '#breakDuration': '5', '#period': 'week' })[selector] || '',
      textContent: '', innerHTML: '', dataset: {}, style: {}, clientWidth: 0, listeners: {},
      classList: { add() {}, remove() {}, toggle() {} },
      addEventListener(type, handler) { (this.listeners[type] ??= []).push(handler); },
      setAttribute() {}, reset() {}, showModal() { this.open = true; }, close() { this.open = false; },
    });
    return elements.get(selector);
  };
  const data = {
    profile: { studyYear: null },
    today: '2026-12-07', tasks,
    subjects,
    sessions, notifications: [], weekDates, focusDays: {}, focusMinutesToday: 0,
    urls: { dashboard: '/dashboard', pomodoro: '/pomodoro', login: '/login', subjects: '/subjects', studyYear: '/profile/study-year' },
  };
  const window = {
    studyPlannerData: data, addEventListener() {}, scrollTo() {},
    sessionStorage: { getItem: (key) => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value) },
  };
  const document = {
    body: { dataset: { userId } },
    querySelector: element, querySelectorAll: () => [], getElementById: () => null,
    addEventListener(type, handler) { if (!documentEvents.has(type)) documentEvents.set(type, []); documentEvents.get(type).push(handler); },
  };
  const fetch = async (url, options) => {
    if (options.method === 'POST') {
      const body = JSON.parse(options.body);
      if (body.action !== 'start') requests.push({ url, body });
      if (url === data.urls.pomodoro && body.study_session_id) {
        const session = data.sessions.find((item) => item[0] === body.study_session_id);
        if (body.action === 'start') session[8] = 'in_progress';
        else {
          session[13] = Number(session[13] || 0) + body.duration_minutes;
          const minutes = (value) => Number(value.slice(0, 2)) * 60 + Number(value.slice(3, 5));
          session[8] = session[13] >= minutes(session[6]) - minutes(session[4]) ? 'completed' : 'in_progress';
        }
      }
      if (url === data.urls.studyYear) data.profile.studyYear = body.study_year;
    }
    return { ok: true, status: 200, redirected: false, headers: { get: () => 'application/json' }, json: async () => data };
  };
  class ClockDate extends Date {
    constructor(...args) { super(...(args.length ? args : [clock.now])); }
    static now() { return clock.now; }
  }
  runInNewContext(script + (management ? '\n' + readFileSync(resolve(__dirname, '../../public/assets/management.js'), 'utf8') : ''), {
    window, document, fetch, Date: ClockDate, Intl, navigator: { onLine: false },
    history: { replaceState() {} }, location: { hash: '#focus' },
    setInterval: (callback) => { const id = ++sequence; intervals.set(id, callback); return id; },
    clearInterval: (id) => intervals.delete(id), setTimeout: () => 1, clearTimeout() {},
  });
  return {
    storage, clock, requests, sessions, element, clockFormat: window.studyPlannerTime, planner: window.studyPlanner,
    openSubject: (id = null) => {
      if (id === null) return element('#addSubject').onclick();
      const event = { target: { closest: (selector) => selector === '[data-edit-subject]' ? { dataset: { editSubject: id } } : null } };
      (documentEvents.get('click') || []).forEach((handler) => handler(event));
    },
    submitSubject: async () => {
      element('#subjectForm').listeners.submit.forEach((handler) => handler({ preventDefault() {}, submitter: element('#subjectSubmit') }));
      await new Promise(setImmediate);
    },
    toggle: () => element('#timerToggle').onclick(),
    reset: () => element('#timerReset').onclick(),
    tick: (seconds) => { clock.now += seconds * 1000; [...intervals.values()].forEach((callback) => callback()); },
    time: () => element('#timer').textContent,
  };
}

test('focus suggestions and switching exclude exams even when their subject needs more progress', () => {
  const subjects = [
    { id: '2', name: 'Session subject', difficulty: 'medium', progress: 50 },
    { id: '3', name: 'Exam only subject', difficulty: 'hard', progress: 0 },
  ];
  const tasks = [{ id: '20', subjectId: '3', subject: 'Exam only subject', title: 'Exam only', type: 'exam', done: false, date: '2026-12-07' }];
  const timer = page({ subjects, tasks });
  assert.equal(timer.element('#focusTask').textContent, 'Project');
  assert.match(timer.element('#needsFocus').innerHTML, /Session subject/);
  assert.doesNotMatch(timer.element('#needsFocus').innerHTML, /Exam only subject/);
  timer.element('#changeFocus').onclick();
  assert.equal(timer.element('#focusTask').textContent, 'Project');
  const empty = page({ subjects, tasks, sessions: [] });
  assert.equal(empty.element('#focusTask').textContent, 'لا توجد مهام معلقة');
  assert.equal(empty.element('#needsFocus').innerHTML, 'لا توجد مهام متبقية');
});

test('focus changes only between unfinished sessions and refuses work without one', async () => {
  const timer = page({ sessions: [
    ['1', 'Math', 'First session', 'الأحد', '09:00', '2026-12-07', '10:00', '', 'scheduled', '2', 'First session'],
    ['2', 'Math', 'Second session', 'الأحد', '10:00', '2026-12-07', '11:00', '', 'in_progress', '2', 'Second session'],
    ['3', 'Math', 'Completed session', 'الأحد', '11:00', '2026-12-07', '12:00', '', 'completed', '2', 'Completed session'],
  ] });
  assert.equal(timer.element('#focusTask').textContent, 'First session');
  timer.element('#changeFocus').onclick();
  assert.equal(timer.element('#focusTask').textContent, 'Second session');
  timer.element('#changeFocus').onclick();
  assert.equal(timer.element('#focusTask').textContent, 'First session');
  const empty = page({ sessions: [] });
  await empty.toggle();
  empty.tick(60);
  assert.equal(empty.time(), '25:00');
  assert.equal(empty.requests.length, 0);
});

test('thirty minute task runs twenty five minutes then only five after a break', async () => {
  const first = page({ sessions: [['1', 'Math', 'Project', 'الأحد', '09:00', '2026-12-07', '09:30', '/sessions/1', 'scheduled', '2', 'Project', '', '', 0]] });
  await first.toggle();
  assert.equal(first.sessions[0][8], 'in_progress');
  first.tick(1500);
  await new Promise(setImmediate);
  assert.equal(first.sessions[0][13], 25);
  assert.equal(first.time(), '05:00');
  await first.toggle();
  first.tick(300);
  await new Promise(setImmediate);
  assert.equal(first.time(), '05:00');
  const restored = page(first);
  assert.equal(restored.time(), '05:00');
  await restored.toggle();
  restored.tick(300);
  await new Promise(setImmediate);
  assert.equal(restored.sessions[0][8], 'completed');
  assert.equal(restored.sessions[0][13], 30);
  assert.equal(restored.requests.reduce((sum, item) => sum + item.body.duration_minutes, 0), 30);
});

test('running timer resumes after refresh and includes time spent reloading', async () => {
  const first = page();
  await first.toggle();
  first.tick(40);
  assert.equal(first.time(), '24:20');
  first.clock.now += 10000;
  const restored = page(first);
  assert.equal(restored.time(), '24:10');
  restored.tick(5);
  assert.equal(restored.time(), '24:05');
});

test('paused timer remains paused after refresh', async () => {
  const first = page();
  await first.toggle();
  first.tick(30);
  await first.toggle();
  first.clock.now += 60000;
  const restored = page(first);
  assert.equal(restored.time(), '24:30');
  restored.tick(10);
  assert.equal(restored.time(), '24:30');
  await restored.toggle();
  restored.tick(5);
  assert.equal(restored.time(), '24:25');
});

test('timer settings survive refresh and reset replaces the saved session', async () => {
  const first = page();
  first.element('#workDuration').value = '45';
  first.element('#breakDuration').value = '10';
  first.element('#workDuration').onchange();
  await first.toggle();
  first.tick(80);
  const restored = page(first);
  assert.equal(restored.time(), '43:40');
  assert.equal(restored.element('#breakDuration').value, '10');
  restored.reset();
  const reset = page(restored);
  assert.equal(reset.time(), '45:00');
  reset.tick(10);
  assert.equal(reset.time(), '45:00');
});

test('elapsed work session switches to break and is logged once after refresh', async () => {
  const first = page();
  await first.toggle();
  first.clock.now += 1600000;
  const restored = page(first);
  await new Promise(setImmediate);
  assert.equal(restored.time(), '05:00');
  assert.equal(restored.requests.length, 1);
  assert.equal(restored.requests[0].body.subject_id, '2');
  assert.equal(restored.requests[0].body.duration_minutes, 25);
  assert.equal(restored.requests[0].body.study_session_id, '1');
  assert.match(restored.requests[0].body.cycle_id, /^[0-9a-f-]{36}$/);
  const again = page(restored);
  await new Promise(setImmediate);
  assert.equal(again.requests.length, 1);
  assert.equal(again.time(), '05:00');
});

test('break timer resumes after refresh without logging another work session', async () => {
  const first = page();
  await first.toggle();
  first.tick(1500);
  await new Promise(setImmediate);
  await first.toggle();
  first.tick(90);
  const restored = page(first);
  assert.equal(restored.time(), '03:30');
  assert.equal(restored.element('#timerMode').textContent, 'وقت الاستراحة');
  restored.tick(210);
  await new Promise(setImmediate);
  const nextWork = page(restored);
  assert.equal(nextWork.time(), '25:00');
  assert.equal(nextWork.requests.length, 1);
});

test('delayed browser ticks use elapsed time rather than interval count', async () => {
  const timer = page();
  await timer.toggle();
  timer.tick(120);
  assert.equal(timer.time(), '23:00');
});

test('saved timer is isolated between accounts', async () => {
  const first = page();
  await first.toggle();
  first.tick(40);
  const other = page({ ...first, userId: '99' });
  assert.equal(other.time(), '25:00');
});

test('invalid saved timer falls back to the initial duration', () => {
  const storage = new Map([['study-planner:focus:1', '{invalid']]);
  assert.equal(page({ storage }).time(), '25:00');
});

test('weekly schedule shows seven days and every hour even without sessions', () => {
  const planner = page();

  const html = planner.element('#scheduleGrid').innerHTML;

  assert.deepEqual([...html.matchAll(/<div class="day">([^<]+)<\/div>/g)].map((match) => match[1]), [
    'الوقت', 'الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت',
  ]);
  assert.deepEqual([...html.matchAll(/<div class="hour"[^>]*>([^<]+)<\/div>/g)].map((match) => match[1]), [
    '12:00 AM', '1:00 AM', '2:00 AM', '3:00 AM', '4:00 AM', '5:00 AM', '6:00 AM', '7:00 AM',
    '8:00 AM', '9:00 AM', '10:00 AM', '11:00 AM', '12:00 PM', '1:00 PM', '2:00 PM', '3:00 PM',
    '4:00 PM', '5:00 PM', '6:00 PM', '7:00 PM', '8:00 PM', '9:00 PM', '10:00 PM', '11:00 PM',
  ]);
});

test('weekly schedule preserves weekend sessions and non-hourly start times without duplicate rows', () => {
  const sessions = [
    ['1', 'Math', 'Review', 'الأحد', '09:00', '2026-12-13', '10:00', '/schedule/1', 'scheduled'],
    ['2', 'Physics', 'Practice', 'الجمعة', '08:30', '2026-12-11', '09:30', '/schedule/2', 'scheduled'],
    ['3', 'Chemistry', 'Reading', 'السبت', '23:45', '2026-12-12', '23:55', '/schedule/3', 'scheduled'],
  ];

  const html = page({ sessions }).element('#scheduleGrid').innerHTML;
  const hours = [...html.matchAll(/<div class="hour"[^>]*>([^<]+)<\/div>/g)].map((match) => match[1]);

  assert.equal(hours.length, 26);
  assert.equal(new Set(hours).size, 26);
  assert.ok(hours.indexOf('8:00 AM') < hours.indexOf('8:30 AM'));
  assert.ok(hours.indexOf('8:30 AM') < hours.indexOf('9:00 AM'));
  assert.equal(hours.at(-1), '11:45 PM');
  assert.deepEqual([...html.matchAll(/data-session="([^"]+)"/g)].map((match) => match[1]), ['2', '1', '3']);
});

test('weekly schedule renders deadline markers for tasks and exams within the shown week', () => {
  const tasks = [
    { id: '10', subjectId: '2', subject: 'Math', title: 'Homework', done: false, type: 'task', date: '2026-12-07', dueAt: '2026-12-07T17:30' },
    { id: '11', subjectId: '3', subject: 'Physics', title: 'Final exam', done: false, type: 'exam', date: '2026-12-09', dueAt: '2026-12-09T12:00' },
    { id: '12', subjectId: '2', subject: 'Math', title: 'Done task', done: true, type: 'task', date: '2026-12-07', dueAt: '2026-12-07T10:00' },
    { id: '13', subjectId: '2', subject: 'Math', title: 'Next month', done: false, type: 'task', date: '2027-01-05', dueAt: '2027-01-05T09:00' },
  ];
  const weekDates = { 'الأحد': '2026-12-06', 'الإثنين': '2026-12-07', 'الثلاثاء': '2026-12-08', 'الأربعاء': '2026-12-09', 'الخميس': '2026-12-10', 'الجمعة': '2026-12-11', 'السبت': '2026-12-12' };

  const subjects = [{ id: '2', name: 'Math', difficulty: 'hard', progress: 0, color: '#8abc3f' }, { id: '3', name: 'Physics', difficulty: 'medium', progress: 0 }];
  const html = page({ sessions: [], subjects, tasks, weekDates }).element('#scheduleGrid').innerHTML;

  assert.match(html, /task-marker[^"]*" data-edit="10"[^>]*>.*⏰ Homework/s);
  assert.match(html, /exam-marker[^"]*" data-edit="11"[^>]*>.*✍ Final exam/s);
  assert.match(html, /--subject-color:#8abc3f/);
  assert.match(html, /task-marker[^"]*is-done[^"]*" data-edit="12"[^>]*>.*مهمة مكتملة/s);
  assert.doesNotMatch(html, /data-edit="13"/);
  assert.match(html, /17:30|5:30 PM/);
  assert.match(html, /12:00 PM/);
});

test('clock formatting and input conversion distinguish midnight, noon and evening', () => {
  const { clockFormat } = page();
  const cases = [
    ['00:00', '12:00 AM', '12', '00', 'AM'],
    ['00:05', '12:05 AM', '12', '05', 'AM'],
    ['09:30', '9:30 AM', '9', '30', 'AM'],
    ['12:00', '12:00 PM', '12', '00', 'PM'],
    ['12:45', '12:45 PM', '12', '45', 'PM'],
    ['13:00', '1:00 PM', '1', '00', 'PM'],
    ['23:59', '11:59 PM', '11', '59', 'PM'],
  ];

  for (const [stored, displayed, hour, minute, period] of cases) {
    assert.equal(clockFormat.format(stored), displayed);
    assert.equal(clockFormat.to24(hour, minute, period), stored);
  }
});

test('clock inputs reject invalid hours and minutes instead of storing an incorrect time', () => {
  const { clockFormat } = page();

  for (const [hour, minute, period] of [['', '00', 'AM'], ['0', '00', 'AM'], ['13', '00', 'PM'], ['1', '60', 'AM'], ['1', '00', 'invalid']]) {
    assert.equal(clockFormat.to24(hour, minute, period), '');
  }
});

test('existing notification times are converted without changing already formatted times', () => {
  const { clockFormat } = page();

  assert.equal(clockFormat.text('Session 2026-12-09 at 23:45 and 00:05:00.'), 'Session 2026-12-09 at 11:45 PM and 12:05 AM.');
  assert.equal(clockFormat.text('Session at 1:30 PM and 9:10 AM.'), 'Session at 1:30 PM and 9:10 AM.');
});

test('subject colors follow the subject across cards, tasks, schedule, reviews and focus and can return to defaults', async () => {
  const subjects = [{ id: '2', name: 'Math', difficulty: 'hard', progress: 0, color: '#8abc3f', priority: 2 }];
  const sessions = [['1', 'Math', 'Review', 'الإثنين', '09:00', '2026-12-07', '10:00', '/schedule/1', 'scheduled', '2']];
  const selectors = ['#subjectsGrid', '#taskList', '#scheduleGrid', '#dailySessions', '#upcomingReviews', '#focusSubject', '#needsFocus', '#upcomingTasks'];

  const screen = page({ subjects, sessions });

  for (const selector of selectors) assert.match(screen.element(selector).innerHTML, /--subject-color:#8abc3f/);
  assert.match(screen.element('#subjectsGrid').innerHTML, /الأولوية: منخفضة/);
  subjects[0].color = null;
  await screen.planner.refresh();
  for (const selector of selectors) assert.doesNotMatch(screen.element(selector).innerHTML, /--subject-color:/);
});

test('subject color rendering rejects unsafe CSS and chooses readable text for light and dark colors', () => {
  const subject = { id: '2', name: '<img src=x onerror=alert(1)>', difficulty: 'medium', progress: 0 };

  const unsafe = page({ subjects: [{ ...subject, color: '#ffffff;position:fixed' }] }).element('#subjectsGrid').innerHTML;

  assert.doesNotMatch(unsafe, /--subject-color:|<img/);
  assert.match(unsafe, /&lt;img/);
  assert.match(page({ subjects: [{ ...subject, color: '#000000' }] }).element('#subjectsGrid').innerHTML, /--subject-contrast:#ffffff/);
  assert.match(page({ subjects: [{ ...subject, color: '#ffffff' }] }).element('#subjectsGrid').innerHTML, /--subject-contrast:#000000/);
});

test('subject priorities use low, medium and high while preserving existing numeric values when unchanged', () => {
  const { planner } = page();

  for (const [current, level] of [[1, 'low'], [2, 'low'], [3, 'medium'], [4, 'high'], [5, 'high']]) {
    assert.equal(planner.priorityLevel(current), level);
    assert.equal(planner.priorityValue(level, current), current);
  }
  assert.equal(planner.priorityValue('high', 2), 5);
  assert.equal(planner.priorityValue('low', 4), 1);
});

test('new subject forms save existing priority choices without forcing a custom color', async () => {
  for (const [level, expected] of [['low', 1], ['medium', 3], ['high', 5]]) {
    const screen = page({ management: true });
    screen.openSubject();
    screen.element('#subjectName').value = 'New subject';
    screen.element('#subjectPriority').value = level;

    await screen.submitSubject();

    assert.equal(screen.requests[0].url, '/subjects');
    assert.equal(screen.requests[0].body.color, null);
    assert.equal(screen.requests[0].body.priority, expected);
    assert.equal(screen.element('#subjectDialog').open, false);
  }
});

test('subject editors can clear or select a color without changing the stored priority', async () => {
  const subject = { id: '2', name: 'Math', difficulty: 'hard', progress: 0, color: '#8abc3f', priority: 2, updateUrl: '/subjects/2' };
  const screen = page({ management: true, subjects: [subject] });
  screen.openSubject('2');
  assert.equal(screen.element('#subjectPriority').value, 'low');
  assert.equal(screen.element('#subjectColor').value, '#8abc3f');
  assert.equal(screen.element('#subjectSubmit').textContent, 'حفظ التغييرات');
  screen.element('#resetSubjectColor').onclick();

  await screen.submitSubject();

  assert.equal(screen.requests[0].url, '/subjects/2');
  assert.equal(screen.requests[0].body.color, null);
  assert.equal(screen.requests[0].body.priority, 2);
  screen.openSubject('2');
  screen.element('#subjectColor').value = '#123456';
  screen.element('#subjectColor').oninput();
  await screen.submitSubject();
  assert.equal(screen.requests[1].body.color, '#123456');
  assert.equal(screen.requests[1].body.priority, 2);
});

test('study year settings update the sidebar immediately and restore the default label when cleared', async () => {
  const screen = page({ management: true });
  const submit = () => screen.element('#studyYearForm').listeners.submit[0]({ preventDefault() {}, submitter: screen.element('#studyYearForm button') });
  screen.element('#studyYear').value = '  الصف الثاني الثانوي  ';

  submit();
  await new Promise(setImmediate);

  assert.equal(screen.requests[0].url, '/profile/study-year');
  assert.equal(screen.requests[0].body.study_year, 'الصف الثاني الثانوي');
  assert.equal(screen.element('#studyYearLabel').textContent, 'الصف الثاني الثانوي');
  assert.equal(screen.element('#studyYear').value, 'الصف الثاني الثانوي');
  screen.element('#studyYear').value = '';
  submit();
  await new Promise(setImmediate);
  assert.equal(screen.requests[1].body.study_year, null);
  assert.equal(screen.element('#studyYearLabel').textContent, 'مساحتك الدراسية');
});
