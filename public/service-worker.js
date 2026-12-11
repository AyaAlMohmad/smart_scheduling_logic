self.addEventListener("push", (event) => {
  if (!event.data) return;
  let message;
  try { message = event.data.json(); }
  catch { message = { title: "رفيق الدراسة", body: event.data.text() }; }
  event.waitUntil(self.registration.showNotification(message.title || "رفيق الدراسة", {
    body: message.body || "", dir: "rtl", lang: "ar", tag: message.tag,
    data: { url: message.data?.url || "/dashboard" },
  }));
});
self.addEventListener("notificationclick", (event) => {
  event.notification.close();
  const target = new URL(event.notification.data?.url || "/dashboard", self.location.origin);
  if (target.origin !== self.location.origin) return;
  event.waitUntil(self.clients.matchAll({ type: "window", includeUncontrolled: true }).then(async (clients) => {
    const existing = clients.find((client) => new URL(client.url).origin === target.origin);
    if (existing) { await existing.navigate(target.href); return existing.focus(); }
    return self.clients.openWindow(target.href);
  }));
});
