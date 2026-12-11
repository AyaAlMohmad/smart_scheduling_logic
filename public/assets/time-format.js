(() => {
  "use strict";
  const pickers = new WeakMap();
  let sequence = 0;
  function format(value) {
    const match = String(value ?? "").match(/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/);
    if (!match) return String(value ?? "");
    const hour = Number(match[1]);
    return `${hour % 12 || 12}:${match[2]} ${hour < 12 ? "AM" : "PM"}`;
  }
  function to24(hour, minute, period) {
    if (!/^(?:[1-9]|1[0-2])$/.test(String(hour)) || !/^[0-5]\d$/.test(String(minute)) || !["AM", "PM"].includes(period)) return "";
    return `${String(Number(hour) % 12 + (period === "PM" ? 12 : 0)).padStart(2, "0")}:${minute}`;
  }
  function text(value) {
    return String(value ?? "").replace(/\b(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?\b(?:\s*(?:AM|PM))?/gi, (time) => /(?:AM|PM)$/i.test(time) ? time : format(time));
  }
  function dateTime(value) {
    const date = new Date(value);
    return date.toLocaleDateString("ar") + " " + date.toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit", hour12: true });
  }
  function fields(root, selector) {
    return [...(root.matches?.(selector) ? [root] : []), ...root.querySelectorAll(selector)];
  }
  function sync(root = document) {
    fields(root, "[data-time12-source]").forEach((source) => pickers.get(source)?.sync());
  }
  function enhance(root = document) {
    fields(root, "[data-clock-text]").forEach((element) => { element.textContent = text(element.textContent); });
    fields(root, 'input[type="time"], input[type="datetime-local"]').forEach((source) => {
      if (pickers.has(source)) return;
      const withDate = source.type === "datetime-local";
      const required = source.required;
      const labels = [...(source.labels || [])];
      const label = source.getAttribute("aria-label") || labels[0]?.textContent.trim() || "الوقت";
      const wrapper = document.createElement("span");
      wrapper.className = "time12-picker";
      wrapper.dir = "ltr";
      wrapper.style.cssText = "display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;min-width:0";
      const makeSelect = (name, values) => {
        const select = document.createElement("select");
        select.setAttribute("aria-label", label + " — " + name);
        select.required = required;
        select.className = source.className;
        select.style.minWidth = "0";
        values.forEach(([value, title]) => select.add(new Option(title, value)));
        wrapper.append(select);
        return select;
      };
      const hour = makeSelect("الساعة", [["", "—"], ...Array.from({ length: 12 }, (_, index) => [String(index + 1), String(index + 1)])]);
      const minute = makeSelect("الدقائق", Array.from({ length: 60 }, (_, index) => { const value = String(index).padStart(2, "0"); return [value, value]; }));
      const period = makeSelect("AM / PM", [["AM", "AM"], ["PM", "PM"]]);
      hour.id = "time12-hour-" + ++sequence;
      labels.forEach((element) => { element.htmlFor = hour.id; });
      let date = null;
      if (withDate) {
        date = document.createElement("input");
        date.type = "date";
        date.required = required;
        date.className = source.className;
        date.setAttribute("aria-label", label + " — التاريخ");
        date.style.gridColumn = "1 / -1";
        wrapper.prepend(date);
      }
      const update = () => {
        const time = to24(hour.value, minute.value, period.value);
        source.value = time && (!date || date.value) ? (date ? date.value + "T" : "") + time : "";
        source.dispatchEvent(new Event("input", { bubbles: true }));
        source.dispatchEvent(new Event("change", { bubbles: true }));
      };
      [hour, minute, period, date].filter(Boolean).forEach((control) => control.addEventListener("change", update));
      source.type = "text";
      source.hidden = true;
      source.required = false;
      source.dataset.time12Source = "true";
      source.insertAdjacentElement("afterend", wrapper);
      pickers.set(source, { sync() {
        const [day, time] = withDate ? source.value.split("T") : ["", source.value];
        const match = (time || "").match(/^(\d{2}):(\d{2})/);
        hour.value = match ? String(Number(match[1]) % 12 || 12) : "";
        minute.value = match?.[2] || "00";
        period.value = match && Number(match[1]) >= 12 ? "PM" : "AM";
        if (date) {
          date.value = day || "";
          date.min = source.min?.split("T")[0] || "";
          date.max = source.max?.split("T")[0] || "";
        }
      } });
      pickers.get(source).sync();
    });
  }
  window.studyPlannerTime = { format, to24, text, dateTime, enhance, sync };
  enhance();
  document.addEventListener("reset", (event) => queueMicrotask(() => sync(event.target)));
  if (window.MutationObserver) {
    new window.MutationObserver((records) => records.forEach((record) => {
      if (record.type === "attributes" && record.target.open) sync(record.target);
      record.addedNodes?.forEach((node) => { if (node.nodeType === 1) enhance(node); });
    })).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ["open"] });
  }
})();
