(() => {
  "use strict";
  const planner = window.studyPlanner;
  if (!planner) return;
  const { request, save, refresh, perform, toast, esc } = planner;
  const clock = window.studyPlannerTime;
  const $ = (selector) => document.querySelector(selector);
  const data = () => planner.getData();
  const levels = { low: "منخفضة", medium: "متوسطة", high: "مرتفعة" };
  const days = ["الأحد", "الإثنين", "الثلاثاء", "الأربعاء", "الخميس", "الجمعة", "السبت"];
  const difficulties = { easy: "low", medium: "medium", hard: "high" };
  let editingSubject = null, editingSession = null, generateAfterAvailability = false, customSubjectColor = false;
  let notices = data().notifications, unreadCount = notices.filter((notice) => !notice.is_read).length, nextNotices = null;
  let pollTimer = null, polling = false;
  const histories = { focus: null, energy: null };
  const show = (id) => $("#" + id).showModal();
  const close = (id) => $("#" + id).close();
  const subjectOptions = () => data().subjects.map((subject) => `<option value="${subject.id}">${esc(subject.name)}</option>`).join("");
  function renderNotices() {
    $("#notificationList").innerHTML = notices.map((notice) => `<div class="line-item notice ${notice.is_read ? "is-read" : ""}"><div><b>${esc(notice.title)}</b><small>${esc(clock.text(notice.message))}</small><small>${esc(notice.createdAt ? clock.dateTime(notice.createdAt) : "")}</small><div class="action-group">${notice.is_read ? "" : `<button class="text-action" data-read-notice="${notice.id}">تحديد كمقروء</button>`}<button class="text-action danger" data-delete-notice="${notice.id}">حذف</button><button class="text-action" data-notice-target="${esc(["tasks", "schedule", "dashboard"].includes(notice.target) ? notice.target : "dashboard")}">عرض التفاصيل</button></div></div></div>`).join("") || '<p class="muted">لا توجد إشعارات.</p>';
    $("#notifyToggle i").hidden = unreadCount === 0;
    $("#notifyToggle").setAttribute("aria-label", `الإشعارات، ${unreadCount} غير مقروءة`);
    $("#loadMoreNotices").hidden = !nextNotices;
  }
  async function loadNotices(url = data().urls.notifications, append = false) {
    const result = await request(url);
    $("#notificationConnection").textContent = "";
    notices = append ? [...new Map([...notices, ...result.data].map((notice) => [notice.id, notice])).values()] : result.data;
    unreadCount = result.unreadCount;
    nextNotices = result.nextPageUrl;
    renderNotices();
  }
  function render() {
    notices = data().notifications;
    unreadCount = data().unreadNotifications ?? notices.filter((notice) => !notice.is_read).length;
    renderNotices();
  }
  function renderSubjectColor() {
    $("#subjectColorHint").textContent = customSubjectColor ? "سيُطبّق هذا اللون على المادة وجلساتها." : "لون الموقع الافتراضي";
    $("#resetSubjectColor").disabled = !customSubjectColor;
  }
  $("#subjectColor").oninput = $("#subjectColor").onchange = () => { customSubjectColor = true; renderSubjectColor(); };
  $("#resetSubjectColor").onclick = () => { customSubjectColor = false; $("#subjectColor").value = "#7165d8"; renderSubjectColor(); };
  function openSubject(id = null) {
    const subject = data().subjects.find((item) => item.id === id);
    editingSubject = subject?.id || null;
    $("#subjectForm").reset();
    $("#subjectDialogTitle").textContent = subject ? "إدارة المادة" : "إضافة مادة";
    $("#subjectName").value = subject?.name || "";
    $("#subjectDifficulty").value = subject?.difficulty || "medium";
    const color = subject ? planner.subjectColor(subject.id) : null;
    customSubjectColor = Boolean(color);
    $("#subjectColor").value = color || "#7165d8";
    $("#subjectPriority").value = planner.priorityLevel(subject?.priority);
    $("#subjectSubmit").textContent = subject ? "حفظ التغييرات" : "إضافة";
    renderSubjectColor();
    $("#deleteSubject").hidden = !subject;
    show("subjectDialog");
  }
  function submitSubject(event) {
    perform(event.submitter, async () => {
      const subject = data().subjects.find((item) => item.id === editingSubject);
      await save(subject?.updateUrl || data().urls.subjects, subject ? "PATCH" : "POST", {
        name: $("#subjectName").value, difficulty_level: difficulties[$("#subjectDifficulty").value],
        color: customSubjectColor ? $("#subjectColor").value : null,
        priority: planner.priorityValue($("#subjectPriority").value, subject?.priority),
      });
      close("subjectDialog"); toast("تم حفظ المادة");
    });
  }
  function openSession(id = null) {
    if (!data().subjects.length) { toast("أضيفي مادة أولاً."); return; }
    const session = data().sessions.find((item) => item[0] === id);
    editingSession = session?.[0] || null;
    $("#sessionEditorForm").reset();
    $("#sessionEditorTitle").textContent = session ? "إدارة الجلسة" : "إضافة جلسة";
    $("#sessionSubject").innerHTML = subjectOptions();
    if (session) $("#sessionSubject").value = session[9];
    $("#sessionDate").value = session?.[5] || data().today;
    $("#sessionDate").min = session ? "" : data().today;
    $("#sessionStart").value = session?.[4] || "09:00";
    $("#sessionEnd").value = session?.[6] || "10:00";
    $("#sessionStatus").value = session?.[8] || "scheduled";
    $("#sessionStatus").disabled = !session;
    $("#sessionNotes").value = session?.[10] || "";
    $("#deleteSession").hidden = $("#autoRescheduleSession").hidden = !session;
    show("sessionEditor");
  }
  function availabilityRow(slot = { day_of_week: 0, start_time: "09:00", end_time: "13:00" }) {
    const row = document.createElement("div");
    row.className = "availability-row";
    row.innerHTML = `<select aria-label="اليوم" data-slot-day>${days.map((day, index) => `<option value="${index}" ${index === Number(slot.day_of_week) ? "selected" : ""}>${day}</option>`).join("")}</select><input type="time" aria-label="من" data-slot-start required value="${esc(slot.start_time)}"><input type="time" aria-label="إلى" data-slot-end required value="${esc(slot.end_time)}"><button class="text-action danger" type="button" data-remove-slot>حذف</button>`;
    $("#availabilityRows").append(row);
  }
  function openAvailability(generate = false) {
    generateAfterAvailability = generate;
    $("#availabilityRows").replaceChildren();
    if (data().availability.length) data().availability.forEach(availabilityRow);
    else availabilityRow();
    show("availabilityEditor");
  }
  async function generateSchedule() {
    if (!data().subjects.length) { toast("أضيفي المواد الدراسية أولاً."); return; }
    if (!data().hasAvailability) { openAvailability(true); return; }
    if (!confirm("سيتم استبدال الجلسات المخططة لهذا الأسبوع بخطة ذكية. هل تريدين المتابعة؟")) return;
    await save(data().urls.generate, "POST", {});
    toast("تم إنشاء الجدول الذكي");
  }
  async function loadHistory(kind, url = data().urls[kind === "focus" ? "focusHistory" : "energyHistory"]) {
    const result = await request(url);
    histories[kind] = result;
    $("#" + kind + "History").innerHTML = result.data.map((record) => `<div class="line-item"><div><b>${kind === "focus" ? planner.subjectLabel(record.subjectId, record.subject) : esc(record.date)}</b><small>${esc(kind === "focus" ? `${clock.text(record.date)} · ${record.minutes} دقيقة` : levels[record.level])}</small></div>${kind === "energy" ? `<button class="text-action" data-edit-energy="${record.id}">تعديل</button>` : ""}<button class="text-action danger" data-delete-record="${record.id}" data-kind="${kind}">حذف</button></div>`).join("") || '<p class="muted">لا توجد سجلات.</p>';
    $("#" + kind + "Previous").disabled = !result.previousPageUrl;
    $("#" + kind + "Next").disabled = !result.nextPageUrl;
  }
  function openEnergy(record = null) {
    $("#energyDate").value = record?.date || data().today;
    $("#energyDate").max = data().today;
    $("#energyDate").readOnly = Boolean(record);
    $("#energyLevel").value = record?.level || "medium";
    show("energyEditor");
  }
  document.addEventListener("click", (event) => {
    const subject = event.target.closest("[data-edit-subject]");
    if (subject) openSubject(subject.dataset.editSubject);
    const cancel = event.target.closest("[data-close-dialog]");
    if (cancel) close(cancel.dataset.closeDialog);
    const removeSlot = event.target.closest("[data-remove-slot]");
    if (removeSlot) removeSlot.closest(".availability-row").remove();
    const editEnergy = event.target.closest("[data-edit-energy]");
    if (editEnergy) openEnergy(histories.energy.data.find((record) => record.id === editEnergy.dataset.editEnergy));
    const deleteRecord = event.target.closest("[data-delete-record]");
    if (deleteRecord) perform(deleteRecord, async () => {
      const kind = deleteRecord.dataset.kind;
      const record = histories[kind].data.find((item) => item.id === deleteRecord.dataset.deleteRecord);
      if (!confirm("حذف هذا السجل نهائياً؟ لا يمكن التراجع عن الحذف.")) return;
      await save(record.deleteUrl, "DELETE"); await loadHistory(kind); toast("تم حذف السجل");
    });
    const read = event.target.closest("[data-read-notice]");
    const remove = event.target.closest("[data-delete-notice]");
    if (read || remove) perform(read || remove, async () => {
      const notice = notices.find((item) => item.id === (read?.dataset.readNotice || remove.dataset.deleteNotice));
      if (remove && !confirm("حذف هذا الإشعار؟")) return;
      await request(read ? notice.readUrl : notice.deleteUrl, read ? "PATCH" : "DELETE", {});
      await loadNotices();
    });
    const target = event.target.closest("[data-notice-target]");
    if (target) { $("#closeNotifications").click(); planner.navigate(target.dataset.noticeTarget); }
  });
  $("#addSubject").onclick = () => openSubject();
  $("#deleteTask").onclick = () => perform($("#deleteTask"), async () => {
    const task = planner.getEditingTask();
    if (!task || !confirm(`حذف المهمة «${task.title}» نهائياً؟`)) return;
    await save(task.deleteUrl, "DELETE"); close("taskDialog"); toast("تم حذف المهمة");
  });
  $("#deleteSubject").onclick = () => perform($("#deleteSubject"), async () => {
    const subject = data().subjects.find((item) => item.id === editingSubject);
    if (!subject || !confirm(`حذف «${subject.name}» سيحذف المهام والجلسات المرتبطة بها أيضاً. هل تريدين المتابعة؟`)) return;
    await save(subject.deleteUrl, "DELETE"); close("subjectDialog"); toast("تم حذف المادة");
  });
  const addSessionButton = $("#addSession");
  if (addSessionButton) addSessionButton.onclick = () => openSession();
  $("#sessionEditorForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      const session = data().sessions.find((item) => item[0] === editingSession);
      if ($("#sessionEnd").value <= $("#sessionStart").value) throw new Error("وقت النهاية يجب أن يكون بعد البداية.");
      await save(session?.[7] || data().urls.sessionStore, session ? "PUT" : "POST", {
        subject_id: $("#sessionSubject").value, scheduled_date: $("#sessionDate").value,
        start_time: $("#sessionStart").value, end_time: $("#sessionEnd").value,
        notes: $("#sessionNotes").value, ...(session ? { status: $("#sessionStatus").value } : {}),
      });
      close("sessionEditor"); toast("تم حفظ الجلسة");
    });
  });
  $("#deleteSession").onclick = () => perform($("#deleteSession"), async () => {
    const session = data().sessions.find((item) => item[0] === editingSession);
    if (!session || !confirm("حذف هذه الجلسة نهائياً؟")) return;
    await save(session[11], "DELETE"); close("sessionEditor"); toast("تم حذف الجلسة");
  });
  $("#autoRescheduleSession").onclick = () => perform($("#autoRescheduleSession"), async () => {
    const session = data().sessions.find((item) => item[0] === editingSession);
    if (!confirm("نقل الجلسة تلقائياً إلى أقرب وقت متاح؟")) return;
    await save(session[12], "POST", {}); close("sessionEditor"); toast("تم نقل الجلسة لأقرب وقت متاح");
  });
  $("#addAvailabilityRow").onclick = () => availabilityRow();
  $("#availabilityEditorForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      const slots = [...$("#availabilityRows").children].map((row) => ({ day_of_week: Number(row.querySelector("[data-slot-day]").value), start_time: row.querySelector("[data-slot-start]").value, end_time: row.querySelector("[data-slot-end]").value }));
      if (!slots.length || slots.some((slot) => slot.end_time <= slot.start_time)) throw new Error("أضيفي فترة صحيحة واحدة على الأقل، على أن تكون النهاية بعد البداية.");
      if (data().hasAvailability && !confirm("استبدال أوقات التفرغ المحفوظة بهذه الفترات؟ الجلسات الحالية لن تُحذف.")) return;
      await save(data().urls.availability, "POST", { slots }); close("availabilityEditor"); toast("تم حفظ أوقات التفرغ");
      if (generateAfterAvailability) await generateSchedule();
    });
  });
  $("#autoSchedule").onclick = () => perform($("#autoSchedule"), generateSchedule);
  for (const kind of ["focus", "energy"]) {
    for (const [button, property] of [["Previous", "previousPageUrl"], ["Next", "nextPageUrl"]]) {
      $("#" + kind + button).onclick = () => perform($("#" + kind + button), () => loadHistory(kind, histories[kind][property]));
    }
  }
  $("#addEnergyLog").onclick = () => openEnergy();
  $("#energyEditorForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      await save(data().urls.energy, "POST", { date: $("#energyDate").value, energy_level: $("#energyLevel").value });
      await loadHistory("energy"); close("energyEditor"); toast("تم حفظ مستوى الطاقة");
    });
  });
  $("#logFocus").onclick = () => { $("#focusLogSubject").innerHTML = '<option value="">تركيز حر</option>' + subjectOptions(); show("focusLogEditor"); };
  $("#focusLogForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      await save(data().urls.pomodoro, "POST", { subject_id: $("#focusLogSubject").value || null, duration_minutes: Number($("#focusLogMinutes").value) });
      await loadHistory("focus"); close("focusLogEditor"); toast("تم تسجيل الجلسة");
    });
  });
  $("#profileForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      await request(data().urls.profile, "PATCH", { name: $("#profileName").value, email: $("#profileEmail").value });
      location.reload();
    });
  });
  $("#studyYearForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      await save(data().urls.studyYear, "PATCH", { study_year: $("#studyYear").value.trim() || null });
      $("#studyYear").value = data().profile?.studyYear || "";
      toast("تم حفظ السنة الدراسية");
    });
  });
  $("#passwordForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      await request(data().urls.password, "PUT", { current_password: $("#currentPassword").value, password: $("#newPassword").value, password_confirmation: $("#confirmPassword").value });
      event.target.reset(); toast("تم تغيير كلمة المرور");
    });
  });
  $("#deleteAccountForm").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => {
      if (!confirm("حذف الحساب وكل بياناته نهائياً؟ لا يمكن التراجع عن هذه العملية.")) return;
      await request(data().urls.deleteAccount, "DELETE", { password: $("#deletePassword").value });
      location.assign(data().urls.home);
    });
  });
  $("#notifyToggle").addEventListener("click", () => perform(null, () => loadNotices()));
  $("#markRead").onclick = () => perform($("#markRead"), async () => { await request(data().urls.readAll, "POST", {}); await loadNotices(); toast("تم تحديد الإشعارات كمقروءة"); });
  $("#loadMoreNotices").onclick = () => perform($("#loadMoreNotices"), () => loadNotices(nextNotices, true));
  const pushSupported = () => window.isSecureContext && "serviceWorker" in navigator && "PushManager" in window && "Notification" in window;
  async function disablePush() {
    if (!pushSupported()) return;
    const registration = await navigator.serviceWorker.getRegistration(data().push.workerUrl);
    const subscription = await registration?.pushManager.getSubscription();
    if (!subscription) return;
    await request(data().urls.pushDestroy, "DELETE", { endpoint: subscription.endpoint });
    await subscription.unsubscribe();
  }
  $(".logout-form").addEventListener("submit", (event) => {
    event.preventDefault();
    perform(event.submitter, async () => { await disablePush(); event.target.submit(); });
  });
  async function poll() {
    clearTimeout(pollTimer);
    if (polling) return;
    polling = true;
    try { if (!document.hidden && navigator.onLine !== false) await loadNotices(); }
    catch { $("#notificationConnection").textContent = "تعذر تحديث الإشعارات، ستتم إعادة المحاولة تلقائياً."; }
    finally { polling = false; pollTimer = setTimeout(poll, 20000); }
  }
  function onNavigate(id) {
    if (id === "records") perform(null, async () => { await Promise.all([loadHistory("focus"), loadHistory("energy")]); });
    if (id === "settings") $("#studyYear").value = data().profile?.studyYear || "";
  }
  window.studyPlannerManagement = { render, openSession, submitSubject, onNavigate };
  render(); onNavigate(location.hash.slice(1));
  poll();
  document.addEventListener("visibilitychange", () => { if (!document.hidden) poll(); });
})();
