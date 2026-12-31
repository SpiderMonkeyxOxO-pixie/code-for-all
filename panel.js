(function () {
  "use strict";
  var all = function (selector) { return Array.from(document.querySelectorAll(selector)); };
  var one = function (selector) { return document.querySelector(selector); };
  var DAY = 86400000;

  /* ---------- Dates in the reader's own time zone ---------- */

  function daysAgo(date) {
    var midnight = function (d) { return Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()); };
    return Math.round((midnight(new Date()) - midnight(date)) / DAY);
  }

  function dayName(date) {
    var days = daysAgo(date);
    if (days === 0) return "Today";
    if (days === 1) return "Yesterday";
    return date.toLocaleDateString("en", { weekday: "long", month: "long", day: "numeric", year: "numeric" });
  }

  function clock(date) {
    return date.toLocaleTimeString("en", { hour: "numeric", minute: "2-digit" });
  }

  all("time").forEach(function (el) {
    var date = new Date(el.dateTime);
    var short = daysAgo(date) < 2 ? dayName(date) : date.toLocaleDateString("en", { month: "short", day: "numeric", year: "numeric" });
    el.title = date.toLocaleString("en", { dateStyle: "full", timeStyle: "short" });
    el.textContent = el.dataset.format === "time" ? clock(date) : short + ", " + clock(date);
  });

  all("[data-today]").forEach(function (el) {
    el.textContent = new Date().toLocaleDateString("en", { weekday: "long", month: "long", day: "numeric" });
  });

  all("[data-fresh]").forEach(function (el) {
    var date = new Date(el.dataset.fresh * 1000);
    var days = daysAgo(date);
    el.classList.toggle("today", days === 0);
    el.textContent = days === 0 ? "Changed today, " + clock(date) : days === 1 ? "Changed yesterday" : "Changed " + days + " days ago";
  });

  all("[data-by-day]").forEach(function (list) {
    var last;
    Array.from(list.children).forEach(function (row) {
      var day = dayName(new Date(row.dataset.at * 1000));
      if (day !== last) {
        var heading = document.createElement("li");
        heading.className = "day";
        heading.textContent = last = day;
        list.insertBefore(heading, row);
      }
    });
  });

  /* ---------- Small buttons ---------- */

  all("[data-copy]").forEach(function (button) {
    var label = button.textContent;
    var timer;
    button.addEventListener("click", function () {
      navigator.clipboard.writeText(button.dataset.copy).then(
        function () { button.textContent = "Copied"; },
        function () { button.textContent = "Copy failed"; }
      ).then(function () {
        clearTimeout(timer);
        timer = setTimeout(function () { button.textContent = label; }, 1500);
      });
    });
  });

  all("[data-reveal]").forEach(function (button) {
    var input = document.getElementById(button.dataset.reveal);
    button.hidden = false;
    button.addEventListener("click", function () {
      var show = input.type === "password";
      input.type = show ? "text" : "password";
      button.textContent = show ? "Hide" : "Show";
      input.focus();
    });
  });

  /* ---------- Editing the codes ---------- */

  var editor = one("[data-editor]");
  if (!editor) return;
  var inputs = all("[data-editor] input[data-live]");
  var summary = one("[data-summary]");
  var saveButton = one("[data-save]");
  var discardButton = one("[data-discard]");

  // Most codes start with the date, such as 12.31.
  var now = new Date();
  var today = [now.getMonth() + 1, now.getDate()].map(function (n) { return String(n).padStart(2, "0"); }).join(".");
  function withToday(code) { return today + code.replace(/^\d{1,2}\.\d{1,2}/, ""); }

  function refresh() {
    var changed = inputs.filter(function (input) {
      var isChanged = input.value.trim() !== input.dataset.live;
      input.classList.toggle("changed", isChanged);
      one('[data-date-for="' + input.id + '"]').hidden = withToday(input.value) === input.value;
      return isChanged;
    });
    summary.textContent = changed.length ? "" : "No changes yet";
    changed.forEach(function (input, i) {
      var code = document.createElement("b");
      code.textContent = input.value.trim() || "(empty)";
      summary.append(i ? ", " : "", input.dataset.name + " will change to ", code);
    });
    saveButton.disabled = !changed.length;
    discardButton.hidden = !changed.length;
    one(".savebar").classList.toggle("active", changed.length > 0);
  }

  all("[data-date-for]").forEach(function (button) {
    var input = document.getElementById(button.dataset.dateFor);
    button.textContent = "Start with " + today;
    button.addEventListener("click", function () {
      input.value = withToday(input.value);
      input.focus();
      refresh();
    });
  });

  discardButton.addEventListener("click", function () {
    inputs.forEach(function (input) { input.value = input.dataset.live; });
    refresh();
    inputs[0].focus();
  });

  editor.addEventListener("input", refresh);
  refresh();

  /* ---------- Site status ---------- */

  var LABELS = { connected: "Connected", missing: "Not connected", unknown: "Couldn't check" };
  var badges = all("[data-site]");
  badges.forEach(function (el) { el.textContent = "Checking…"; });

  fetch("./?status", { credentials: "same-origin" })
    .then(function (response) { return response.ok ? response.json() : {}; })
    .catch(function () { return {}; })
    .then(function (result) {
      var sites = result.sites || {};
      badges.forEach(function (el) {
        var state = LABELS[sites[el.dataset.site]] ? sites[el.dataset.site] : "unknown";
        el.className = state;
        el.textContent = LABELS[state];
      });
      one("[data-connect]").hidden = !badges.some(function (el) { return el.className === "missing"; });
    });
})();
