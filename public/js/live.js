(function () {
  function fmt(totalSeconds) {
    var s = Math.abs(Math.round(totalSeconds));
    var d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    if (d > 0) return d + 'd ' + h + 'h ' + String(m).padStart(2, '0') + 'm';
    if (h > 0) return h + 'h ' + String(m).padStart(2, '0') + 'm ' + String(sec).padStart(2, '0') + 's';
    return m + 'm ' + String(sec).padStart(2, '0') + 's';
  }
  function tick() {
    var now = Date.now() / 1000;
    document.querySelectorAll('[data-live-due]').forEach(function (el) {
      var diff = parseInt(el.getAttribute('data-live-due'), 10) - now;
      el.textContent = diff >= 0 ? 'due in ' + fmt(diff) : 'overdue by ' + fmt(diff);
      var clock = el.closest('.clock');
      if (clock && diff < 0 && !clock.classList.contains('breached')) {
        clock.classList.remove('ok', 'warning');
        clock.classList.add('breached');
      }
    });
  }
  tick();
  setInterval(tick, 1000);
  // Re-render server-side working-time figures once a minute.
  if (document.querySelector('[data-live-due]')) {
    setTimeout(function () { window.location.reload(); }, 60000);
  }
})();
