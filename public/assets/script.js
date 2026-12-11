/* Mock data is isolated for easy replacement with Laravel/Blade JSON. */
(() => {
  "use strict";
  let data = window.studyPlannerData;
  if (!data) return;
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  const formatTime = window.studyPlannerTime.format;
  const difficulty = { easy: "low", medium: "medium", hard: "high" };
  const difficultyLabels = { easy: "سهل", medium: "متوسط", hard: "صعب" };
  const priorityLabels = { low: "منخفضة", medium: "متوسطة", high: "عالية" };
  function priorityLevel(value) {
    const priority = Number(value ?? 3);
    return priority >= 4 ? "high" : priority <= 2 ? "low" : "medium";
  }
  function priorityValue(level, current) {
    return current != null && priorityLevel(current) === level ? Number(current) : ({ low: 1, medium: 3, high: 5 }[level] ?? 3);
  }
  function subjectColor(id) {
    const color = data.subjects.find((subject) => subject.id === String(id))?.color;
    return /^#[0-9a-f]{6}$/i.test(color || "") ? color : null;
  }
  function subjectStyle(id) {
    const color = subjectColor(id);
    if (!color) return "";
    const linear = (channel) => channel <= .04045 ? channel / 12.92 : ((channel + .055) / 1.055) ** 2.4;
    const [red, green, blue] = [1, 3, 5].map((offset) => linear(parseInt(color.slice(offset, offset + 2), 16) / 255));
    const contrast = .2126 * red + .7152 * green + .0722 * blue > .179 ? "#000000" : "#ffffff";
    return ` style="--subject-color:${color};--subject-soft:${color}18;--subject-contrast:${contrast};--subject-track:${contrast}33"`;
  }
  function subjectLabel(id, name) {
    return `<span class="subject-label"${subjectStyle(id)}>${esc(name)}</span>`;
  }
  const advice = {
    low: "طاقتك منخفضة؛ سنقترح مراجعات خفيفة ومهام قصيرة.",
    medium: "توازن بين المراجعة والمهام المتوسطة.",
    high: "طاقتك عالية؛ وقت مناسب للمواد الصعبة.",
  };
  let filter = "all", editingTask = null, focusId = null, focusSubjectId = null;
  let timer = { left: 1500, total: 1500, mode: "work", run: false, id: null, subjectId: null, endsAt: null };
  let pendingFocus = null;
  const timerStorageKey = "study-planner:focus:" + document.body.dataset.userId;
  let storageWarningShown = false;
  function toast(message) {
    $("#toast").textContent = message;
    $("#toast").classList.add("show");
    clearTimeout(toast.timeout);
    toast.timeout = setTimeout(() => $("#toast").classList.remove("show"), 5000);
  }
  async function request(url, method = "GET", payload) {
    const response = await fetch(url, {
      method: ["GET", "POST"].includes(method) ? method : "POST",
      credentials: "same-origin",
      headers: { Accept: "application/json", "Content-Type": "application/json", "X-CSRF-TOKEN": $('meta[name="csrf-token"]').content, ...(!["GET", "POST"].includes(method) ? { "X-HTTP-Method-Override": method } : {}) },
      body: payload === undefined ? undefined : JSON.stringify(payload),
    });
    if (response.status === 401 || (response.redirected && response.url.split("?")[0] === data.urls.login)) {
      location.assign(data.urls.login);
      throw new Error("انتهت الجلسة، يرجى تسجيل الدخول.");
    }
    if (!response.ok) {
      const result = response.headers.get("content-type")?.includes("application/json") ? await response.json() : {};
      throw new Error(response.status === 419 ? "انتهت صلاحية الصفحة، يرجى تحديثها ثم المحاولة." : Object.values(result.errors || {}).flat().join(" — ") || "تعذر حفظ التغييرات. يرجى المحاولة مجدداً.");
    }
    return response.headers.get("content-type")?.includes("application/json") ? response.json() : null;
  }
  async function refresh() {
    data = await request(data.urls.dashboard);
    render();
  }
  async function save(url, method, payload) {
    await request(url, method, payload);
    await refresh();
  }
  async function perform(element, action) {
    if (element?.dataset.busy) return;
    if (element) { element.dataset.busy = "true"; element.disabled = true; }
    try { await action(); }
    catch (error) { toast(error.message || "تعذر الاتصال بالخادم."); }
    finally { if (element) { delete element.dataset.busy; element.disabled = false; } }
  }
  const titles = Object.fromEntries($$(".page").map((p) => [p.id, p.dataset.title]));
  function navigate(id) {
    const page = document.getElementById(id);
    if (!page?.classList.contains("page")) return;
    $$(".page").forEach((p) => p.classList.toggle("active", p === page));
    $$(".nav-link").forEach((a) => a.classList.toggle("active", a.hash === "#" + id));
    $("#pageTitle").textContent = titles[id];
    $("#sidebar").classList.remove("open");
    history.replaceState(null, "", "#" + id);
    window.scrollTo({ top: 0, behavior: "smooth" });
    if (id === "analytics") drawChart();
    window.studyPlannerManagement?.onNavigate(id);
  }
  const sessionTasks = () => data.sessions.map((s) => ({
    id: "s" + s[0], title: s[1], subject: s[1], subjectId: s[9], type: "task", kind: "session",
    date: s[5], time: s[4], done: s[8] === "completed", status: s[8], updateUrl: s[7], sessionId: s[0],
  }));
  function renderTasks() {
    const query = $("#search").value.toLowerCase();
    const items = [...data.tasks, ...sessionTasks()].sort((a, b) => (a.date + (a.time || "")).localeCompare(b.date + (b.time || "")));
    const rows = items.filter((t) => (filter === "all" || (filter === "done" && t.done) || (filter === t.type && !t.done)) && (t.title + t.subject).toLowerCase().includes(query));
    $("#taskList").innerHTML = rows.length ? rows.map((t) => `<div class="task-row ${t.done ? "done" : ""}"><input type="checkbox" aria-label="إكمال ${esc(t.title)}" data-done="${t.id}" ${t.done ? "checked" : ""}><div><b>${esc(t.title)}${t.time ? ` <small dir="ltr">${esc(formatTime(t.time))}</small>` : ""}</b><small>${subjectLabel(t.subjectId, t.subject)}</small></div><span class="tag ${t.type === "exam" ? "exam" : ""}">${t.kind === "session" && t.status === "missed" ? "فائتة" : t.type === "exam" ? "اختبار" : "مهمة"}</span><span class="task-date">${esc(t.date)}</span><button data-edit="${t.id}" aria-label="تعديل ${esc(t.title)}">···</button></div>`).join("") : '<p class="muted">لا توجد مهام مطابقة.</p>';
    const completed = data.tasks.filter((t) => t.done).length;
    const rate = data.tasks.length ? Math.round(completed / data.tasks.length * 1000) / 10 : 0;
    $("#completed").textContent = completed;
    $("#remaining").textContent = data.tasks.length - completed;
    $("#progressNumber").textContent = $("#planRate").textContent = $("#analyticsRate").textContent = rate + "%";
    $$('[data-progress-bar]').forEach((bar) => bar.style.width = rate + "%");
    const todayTasks = data.tasks.filter((t) => t.date === data.today);
    $("#todayCount").innerHTML = `${todayTasks.filter((t) => t.done).length} <em>/ ${todayTasks.length}</em>`;
    const upcoming = data.tasks.filter((t) => !t.done && t.date >= data.today);
    const exams = upcoming.filter((t) => t.type === "exam");
    $("#examCount").textContent = exams.length;
    $("#nextExam").textContent = exams.length ? "أقرب اختبار: " + exams[0].date : "لا توجد اختبارات قادمة";
    $("#upcomingTasks").innerHTML = upcoming.slice(0, 5).map((t) => `<div class="line-item"><time>${esc(t.date)}</time><div><b>${esc(t.title)}</b><small>${subjectLabel(t.subjectId, t.subject)} · ${t.type === "exam" ? "اختبار" : "مهمة"}</small></div></div>`).join("") || '<p class="muted">لا توجد مهام قريبة.</p>';
  }
  function renderSubjects() {
    $("#subjectsGrid").innerHTML = data.subjects.map((s) => `<article class="card subject"${subjectStyle(s.id)}><b>${esc(s.name)}</b><p>مستوى الصعوبة: ${difficultyLabels[s.difficulty]}</p><p>الأولوية: ${priorityLabels[priorityLevel(s.priority)]}</p><div class="bar"><i style="width:${Number(s.progress)}%"></i></div><small>${Number(s.progress)}% إنجاز</small><button data-difficulty="${s.id}">تغيير الصعوبة ↻</button><button data-edit-subject="${s.id}">إدارة المادة</button></article>`).join("") || '<p class="muted">أضيفي أول مادة للبدء.</p>';
    const selected = $("#taskSubject").value;
    $("#taskSubject").innerHTML = data.subjects.map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join("");
    if (data.subjects.some((s) => s.id === selected)) $("#taskSubject").value = selected;
  }
  function renderSchedule() {
    const days = ["الأحد", "الإثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"];
    const hours = Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, "0")}:00`);
    const weekDates = Object.values(data.weekDates);
    const taskMarkers = data.tasks.filter((task) => !task.done && weekDates.includes(task.date)).map((task) => ({
      day: days[new Date(task.date + "T00:00:00").getDay()], time: (task.dueAt || "").split("T")[1] || "09:00",
      icon: task.type === "exam" ? "✍" : "⏰", label: task.type === "exam" ? "اختبار" : "مهمة", kind: task.type,
      title: task.title, id: task.id, subjectId: task.subjectId,
    }));
    const times = [...new Set([...hours, ...data.sessions.map((s) => s[4]), ...taskMarkers.map((task) => task.time)])].sort();
    $("#scheduleGrid").style.gridTemplateColumns = `65px repeat(${days.length}, 1fr)`;
    $("#scheduleGrid").innerHTML = '<div class="day">الوقت</div>' + days.map((day) => `<div class="day">${day}</div>`).join("") + times.map((time) => `<div class="hour" dir="ltr">${esc(formatTime(time))}</div>` + days.map((day) => `<div>${data.sessions.filter((s) => s[3] === day && s[4] === time).map((s) => `<button class="session" data-session="${s[0]}"${subjectStyle(s[9])}><b>${esc(s[1])}</b><small>${s[8] === "completed" ? "مهمة مكتملة" : "مهمة"}</small></button>`).join("")}${taskMarkers.filter((task) => task.day === day && task.time === time).map((task) => `<button class="session task-marker ${task.kind === "exam" ? "exam-marker" : ""}" data-goto-task="${task.id}"${subjectStyle(task.subjectId)}><b>${task.icon} ${esc(task.title)}</b><small>${task.label}</small></button>`).join("")}</div>`).join("")).join("");
    $("#sessionDay").innerHTML = Object.entries(data.weekDates).map(([day, date]) => `<option value="${date}">${day}</option>`).join("");
    const sessionRows = (sessions) => sessions.map((s) => `<div class="line-item"><time>${esc(s[5])}<br><span dir="ltr">${esc(formatTime(s[4]))}</span></time><div><b>${subjectLabel(s[9], s[1])}</b><small>${esc(s[2])}</small></div><label>${s[8] === "completed" ? "مكتمل" : "مخطط"}</label></div>`).join("");
    $("#dailySessions").innerHTML = sessionRows(data.sessions.filter((s) => s[5] === data.today)) || '<p class="muted">لا توجد جلسات اليوم.</p>';
    $("#upcomingReviews").innerHTML = sessionRows(data.sessions.filter((s) => s[5] >= data.today && s[8] !== "completed").slice(0, 5)) || '<p class="muted">لا توجد مراجعات مجدولة.</p>';
  }
  function renderFocus() {
    const tasks = data.tasks.filter((t) => !t.done);
    const task = tasks.find((t) => t.id === focusId) || tasks[0];
    focusId = task?.id || null;
    focusSubjectId = task?.subjectId || null;
    $("#focusTask").textContent = task?.title || "لا توجد مهام معلقة";
    const subject = data.subjects.find((s) => s.id === focusSubjectId);
    $("#focusSubject").innerHTML = subject ? `${subjectLabel(subject.id, subject.name)} · مستوى الصعوبة: ${difficultyLabels[subject.difficulty]}` : "أضيفي مهمة لاختيارها أثناء التركيز";
    const needy = [...data.subjects].filter((s) => data.tasks.some((t) => t.subjectId === s.id && !t.done)).sort((a, b) => a.progress - b.progress || ({ hard: 3, medium: 2, easy: 1 }[b.difficulty] - { hard: 3, medium: 2, easy: 1 }[a.difficulty]));
    $("#needsFocus").innerHTML = needy[0] ? subjectLabel(needy[0].id, needy[0].name) : "لا توجد مهام متبقية";
  }
  function render() {
    renderSubjects(); renderTasks(); renderSchedule(); renderFocus();
    $("#studyYearLabel").textContent = data.profile?.studyYear || "مساحتك الدراسية";
    $("#studyHours").innerHTML = `${Math.round(data.focusMinutesToday / 60 * 10) / 10} <em>ساعة</em>`;
    $$('[data-energy]').forEach((b) => b.classList.toggle("chosen", b.dataset.energy === data.energy));
    $("#energyHint").textContent = data.energy ? advice[data.energy] : "اختاري مستوى طاقتك اليوم.";
    if (data.energy) $("#focusAdvice").textContent = advice[data.energy];
    $("#notificationList").innerHTML = data.notifications.map((n) => `<div class="line-item"><div><b>${esc(n.title)}</b><small>${esc(window.studyPlannerTime.text(n.message))}</small></div></div>`).join("") || '<p class="muted">لا توجد إشعارات.</p>';
    $("#notifyToggle i").hidden = !data.notifications.some((n) => !n.is_read);
    drawChart();
    window.studyPlannerManagement?.render();
  }
  document.addEventListener("click", (event) => {
    const link = event.target.closest('a[href^="#"]');
    if (link && document.getElementById(link.hash.slice(1))?.classList.contains("page")) { event.preventDefault(); navigate(link.hash.slice(1)); }
    const gotoTask = event.target.closest("[data-goto-task]");
    if (gotoTask) { navigate("tasks"); $("#search").value = ""; filter = "all"; $$(".filter").forEach((b) => b.classList.toggle("active", b.dataset.filter === "all")); renderTasks(); return; }
    if (event.target.closest("[data-open-task]")) {
      if (!data.subjects.length) { toast("أضيفي مادة أولاً قبل إضافة مهمة."); navigate("subjects"); return; }
      editingTask = null;
      $("#taskForm").reset();
      $("#deleteTask").hidden = true;
      $("#taskDialogTitle").textContent = "إضافة مهمة";
      $("#taskDialog").showModal();
    }
    const filterButton = event.target.closest("[data-filter]");
    if (filterButton) { filter = filterButton.dataset.filter; $$(".filter").forEach((b) => b.classList.toggle("active", b === filterButton)); renderTasks(); }
    const edit = event.target.closest("[data-edit]");
    if (edit) {
      const sessionTask = sessionTasks().find((t) => t.id === edit.dataset.edit);
      if (sessionTask) { window.studyPlannerManagement?.openSession(sessionTask.sessionId); return; }
      const task = data.tasks.find((t) => t.id === edit.dataset.edit);
      editingTask = task.id;
      $("#taskTitle").value = task.title;
      $("#taskSubject").value = task.subjectId;
      $("#taskType").value = task.type;
      $("#taskDate").value = task.dueAt;
      $("#taskDescription").value = task.description || "";
      $("#deleteTask").hidden = false;
      $("#taskPriority").value = task.priority;
      $("#taskDialogTitle").textContent = "تعديل المهمة";
      $("#taskDialog").showModal();
    }
    const difficultyButton = event.target.closest("[data-difficulty]");
    if (difficultyButton) perform(difficultyButton, async () => {
      const subject = data.subjects.find((s) => s.id === difficultyButton.dataset.difficulty);
      const next = { easy: "medium", medium: "hard", hard: "easy" }[subject.difficulty];
      await save(subject.updateUrl, "PATCH", { difficulty_level: difficulty[next] });
      toast("تم تحديث مستوى الصعوبة");
    });
    const sessionButton = event.target.closest("[data-session]");
    if (sessionButton && window.studyPlannerManagement) { window.studyPlannerManagement.openSession(sessionButton.dataset.session); return; }
    if (sessionButton) {
      const session = data.sessions.find((s) => s[0] === sessionButton.dataset.session);
      $("#sessionId").value = session[0];
      $("#sessionName").textContent = session[1];
      $("#sessionDay").value = session[5];
      $("#sessionTime").innerHTML = [...new Set(["09:00", "11:00", "13:00", "15:00", session[4]])].sort().map((time) => `<option value="${esc(time)}">${esc(formatTime(time))}</option>`).join("");
      $("#sessionTime").value = session[4];
      $("#rescheduleDialog").showModal();
    }
  });
  document.addEventListener("change", (event) => {
    if (!event.target.matches("[data-done]")) return;
    const input = event.target;
    const item = data.tasks.find((t) => t.id === input.dataset.done) || sessionTasks().find((t) => t.id === input.dataset.done);
    perform(input, async () => {
      try { await save(item.updateUrl, "PATCH", { status: input.checked ? "completed" : (item.kind === "session" ? "scheduled" : "pending") }); }
      catch (error) { input.checked = item.done; throw error; }
    });
  });
  $("#search").addEventListener("input", renderTasks);
  $("#taskForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      const task = data.tasks.find((t) => t.id === editingTask);
      await save(task?.updateUrl || data.urls.tasks, task ? "PATCH" : "POST", {
        title: $("#taskTitle").value, subject_id: $("#taskSubject").value,
        type: $("#taskType").value === "exam" ? "exam" : "assignment",
        due_date: $("#taskDate").value, priority: $("#taskPriority").value, description: $("#taskDescription").value,
      });
      $("#taskDialog").close();
      event.target.reset();
      editingTask = null;
      toast("تم حفظ المهمة");
    });
  });
  $("#subjectForm").addEventListener("submit", (event) => {
    event.preventDefault();
    if (window.studyPlannerManagement) { window.studyPlannerManagement.submitSubject(event); return; }
    perform(event.submitter, async () => {
      await save(data.urls.subjects, "POST", { name: $("#subjectName").value, difficulty_level: difficulty[$("#subjectDifficulty").value] });
      $("#subjectDialog").close(); event.target.reset(); toast("تمت إضافة المادة");
    });
  });
  $("#rescheduleForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      const session = data.sessions.find((s) => s[0] === $("#sessionId").value);
      const minutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
      const end = minutes($("#sessionTime").value) + minutes(session[6]) - minutes(session[4]);
      if (end >= 1440) throw new Error("اختاري وقتاً يسمح بانتهاء الجلسة في نفس اليوم.");
      await save(session[7], "PUT", {
        scheduled_date: $("#sessionDay").value, start_time: $("#sessionTime").value,
        end_time: String(Math.floor(end / 60)).padStart(2, "0") + ":" + String(end % 60).padStart(2, "0"),
        status: "rescheduled",
      });
      $("#rescheduleDialog").close(); toast("تم تحديث الجدول");
    });
  });
  $("#cancelTask").onclick = () => $("#taskDialog").close();
  $("#addSubject").onclick = () => $("#subjectDialog").showModal();
  $("#cancelSubject").onclick = () => $("#subjectDialog").close();
  $("#cancelReschedule").onclick = () => $("#rescheduleDialog").close();
  $$('[data-energy]').forEach((button) => button.onclick = () => perform(button, async () => {
    await save(data.urls.energy, "POST", { date: data.today, energy_level: button.dataset.energy });
    toast("تم حفظ مستوى الطاقة");
  }));
  $("#autoSchedule").onclick = () => perform($("#autoSchedule"), async () => {
    if (!data.subjects.length) throw new Error("أضيفي المواد الدراسية أولاً.");
    if (!data.hasAvailability) { $("#availabilityDialog").showModal(); return; }
    if (!window.confirm("سيتم استبدال الجلسات المخططة لهذا الأسبوع بخطة ذكية. هل تريدين المتابعة؟")) return;
    await save(data.urls.generate, "POST", {}); toast("تم توزيع الجلسات حسب طاقتك وموادك");
  });
  $("#cancelAvailability").onclick = () => $("#availabilityDialog").close();
  $("#availabilityForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      const start = $("#availableStart").value, end = $("#availableEnd").value;
      if (end <= start) throw new Error("يجب أن يكون وقت النهاية بعد وقت البداية.");
      await save(data.urls.availability, "POST", {
        slots: [...$("#availableDay").selectedOptions].map((option) => ({ day_of_week: Number(option.value), start_time: start, end_time: end })),
      });
      $("#availabilityDialog").close();
      $("#autoSchedule").click();
    });
  });
  function persistTimer() {
    try {
      window.sessionStorage.setItem(timerStorageKey, JSON.stringify({
        version: 1, left: timer.left, total: timer.total, mode: timer.mode,
        run: timer.run, endsAt: timer.endsAt, subjectId: timer.subjectId,
        focusId, pendingFocus,
        workDuration: Number($("#workDuration").value),
        breakDuration: Number($("#breakDuration").value),
      }));
    } catch {
      if (!storageWarningShown) {
        storageWarningShown = true;
        toast("المتصفح يمنع حفظ المؤقت؛ سيُعاد ضبطه عند تحديث الصفحة.");
      }
    }
  }
  function restoreTimer() {
    try {
      const saved = JSON.parse(window.sessionStorage.getItem(timerStorageKey));
      if (!saved || saved.version !== 1 || !["work", "break"].includes(saved.mode)
        || ![25, 30, 45, 50].includes(saved.workDuration) || ![5, 10, 15].includes(saved.breakDuration)
        || saved.total !== (saved.mode === "work" ? saved.workDuration : saved.breakDuration) * 60
        || !Number.isInteger(saved.left) || saved.left < 0 || saved.left > saved.total
        || typeof saved.run !== "boolean" || (saved.run && (!Number.isFinite(saved.endsAt) || saved.endsAt <= 0))) return;
      timer = { ...timer, left: saved.left, total: saved.total, mode: saved.mode, run: saved.run, endsAt: saved.endsAt, subjectId: saved.subjectId };
      focusId = saved.focusId;
      const pending = saved.pendingFocus;
      if (pending && [25, 30, 45, 50].includes(pending.duration_minutes)) pendingFocus = pending;
      $("#workDuration").value = String(saved.workDuration);
      $("#breakDuration").value = String(saved.breakDuration);
    } catch {
      return;
    }
  }
  async function saveFocus() {
    if (!pendingFocus) return;
    await request(data.urls.pomodoro, "POST", pendingFocus);
    pendingFocus = null;
    persistTimer();
    await refresh();
  }
  function updateTimer() {
    if (!timer.run) return false;
    timer.left = Math.max(0, Math.min(timer.total, Math.ceil((timer.endsAt - Date.now()) / 1000)));
    if (timer.left > 0) { paintTimer(); return false; }
    clearInterval(timer.id);
    timer.run = false;
    timer.endsAt = null;
    if (timer.mode === "work") pendingFocus = { subject_id: timer.subjectId, duration_minutes: timer.total / 60 };
    timer.mode = timer.mode === "work" ? "break" : "work";
    timer.total = Number(timer.mode === "work" ? $("#workDuration").value : $("#breakDuration").value) * 60;
    timer.left = timer.total;
    persistTimer();
    paintTimer();
    toast(timer.mode === "break" ? "حان وقت الاستراحة" : "انتهت الاستراحة، لنبدأ من جديد");
    return true;
  }
  function watchTimer() {
    clearInterval(timer.id);
    timer.id = setInterval(() => {
      if (updateTimer()) perform($("#timerToggle"), saveFocus);
    }, 1000);
  }
  $("#timerToggle").onclick = () => perform($("#timerToggle"), async () => {
    await saveFocus();
    if (timer.run) {
      updateTimer();
      clearInterval(timer.id);
      timer.run = false;
      timer.endsAt = null;
      persistTimer();
      paintTimer();
      await saveFocus();
      return;
    }
    if (timer.left === timer.total && timer.mode === "work") timer.subjectId = focusSubjectId;
    timer.run = true;
    timer.endsAt = Date.now() + timer.left * 1000;
    persistTimer();
    paintTimer();
    watchTimer();
  });
  function paintTimer() {
    $("#timer").textContent = String(Math.floor(timer.left / 60)).padStart(2, "0") + ":" + String(timer.left % 60).padStart(2, "0");
    $("#timerMode").textContent = timer.mode === "work" ? "وقت العمل" : "وقت الاستراحة";
    $("#timerCaption").textContent = timer.mode === "work" ? "ركزي على المهمة الحالية" : "استراحة قصيرة";
    $("#timerToggle").textContent = timer.run ? "إيقاف مؤقت Ⅱ" : timer.left < timer.total ? "استئناف ▶" : timer.mode === "work" ? "ابدئي التركيز ▶" : "ابدئي الاستراحة ▶";
  }
  $("#timerReset").onclick = () => {
    clearInterval(timer.id); timer.run = false; timer.mode = "work"; timer.endsAt = null; timer.subjectId = null;
    timer.total = Number($("#workDuration").value) * 60; timer.left = timer.total;
    persistTimer(); paintTimer();
  };
  $("#workDuration").onchange = $("#timerReset").onclick;
  $("#breakDuration").onchange = $("#timerReset").onclick;
  $("#changeFocus").onclick = () => {
    const tasks = data.tasks.filter((t) => !t.done);
    focusId = tasks[(tasks.findIndex((t) => t.id === focusId) + 1) % tasks.length]?.id || null;
    renderFocus();
  };
  function chartDays() {
    const today = new Date(data.today + "T12:00:00");
    const start = $("#period").value === "month" ? new Date(today.getFullYear(), today.getMonth(), 1, 12) : new Date(today.getFullYear(), today.getMonth(), today.getDate() - (today.getDay() + 6) % 7, 12);
    const days = [];
    for (let day = new Date(start); day <= today; day.setDate(day.getDate() + 1)) {
      const key = `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, "0")}-${String(day.getDate()).padStart(2, "0")}`;
      days.push({ date: key, hours: (data.focusDays[key] || 0) / 60, label: $("#period").value === "month" ? String(day.getDate()) : day.toLocaleDateString("ar", { weekday: "short" }) });
    }
    return days;
  }
  function drawChart() {
    const days = chartDays();
    $("#analyticsHours").textContent = Math.round(days.reduce((sum, day) => sum + day.hours, 0) * 10) / 10;
    $("#analyticsPeriod").textContent = $("#period").value === "month" ? "هذا الشهر" : "هذا الأسبوع";
    const canvas = $("#studyChart"), width = canvas.clientWidth;
    if (!width || !canvas.getContext) return;
    const scale = window.devicePixelRatio || 1;
    canvas.width = width * scale; canvas.height = 210 * scale;
    const ctx = canvas.getContext("2d"); ctx.scale(scale, scale);
    const max = Math.max(1, ...days.map((day) => day.hours));
    for (let i = 0; i < 4; i++) { const y = 12 + i * 48; ctx.strokeStyle = "#eeeef4"; ctx.beginPath(); ctx.moveTo(25, y); ctx.lineTo(width - 8, y); ctx.stroke(); }
    days.forEach((day, i) => {
      const slot = (width - 45) / days.length, barWidth = slot * .5, x = 30 + i * slot, height = day.hours / max * 145;
      ctx.fillStyle = "#958ae7"; ctx.beginPath(); ctx.roundRect(x, 160 - height, barWidth, height, Math.min(5, barWidth / 2)); ctx.fill();
      if (days.length <= 7 || i % 5 === 0) { ctx.fillStyle = "#9298a9"; ctx.font = "10px sans-serif"; ctx.textAlign = "center"; ctx.fillText(day.label, x + barWidth / 2, 185); }
    });
  }
  $("#period").onchange = drawChart;
  window.addEventListener("resize", drawChart);
  window.addEventListener("hashchange", () => navigate(location.hash.slice(1) || "dashboard"));
  $("#notifyToggle").onclick = () => { $("#notifications").classList.add("open"); $("#shade").classList.add("open"); };
  function closeNotices() { $("#notifications").classList.remove("open"); $("#shade").classList.remove("open"); }
  $("#closeNotifications").onclick = closeNotices;
  $("#shade").onclick = closeNotices;
  $("#markRead").onclick = () => perform($("#markRead"), async () => { await save(data.urls.readAll, "POST", {}); toast("تم تحديد الإشعارات كمقروءة"); closeNotices(); });
  $("#menuToggle").onclick = () => $("#sidebar").classList.toggle("open");
  $("#today").textContent = new Intl.DateTimeFormat("ar", { weekday: "long", day: "numeric", month: "long" }).format(new Date(data.today + "T12:00:00"));
  window.studyPlanner = {
    getData: () => data, request, save, refresh, perform, toast, navigate, esc,
    subjectColor, subjectLabel, priorityLevel, priorityValue,
    getEditingTask: () => data.tasks.find((task) => task.id === editingTask),
  };
  restoreTimer();
  render(); updateTimer(); paintTimer(); navigate(location.hash.slice(1) || "dashboard");
  if (timer.run) watchTimer();
  if (pendingFocus) perform($("#timerToggle"), saveFocus);
  window.addEventListener("pagehide", persistTimer);
  document.addEventListener("visibilitychange", () => {
    if (updateTimer()) perform($("#timerToggle"), saveFocus);
  });
})();
