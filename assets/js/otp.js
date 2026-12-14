// Use wall-clock time so background tabs and sleeping phones catch up.
function otpCountdown(button, seconds) {
  button.dataset.until = String(Date.now() + Number(seconds || 0) * 1000);
  function tick() {
    if (!button.isConnected || !button.dataset.until) return;
    const remaining = Math.ceil((Number(button.dataset.until) - Date.now()) / 1000);
    if (remaining <= 0) {
      delete button.dataset.until;
      button.disabled = false;
      button.textContent = 'Resend OTP';
      return;
    }
    button.disabled = true;
    const minutes = Math.floor(remaining / 60);
    const time = minutes + ':' + String(remaining % 60).padStart(2, '0');
    button.textContent = 'Resend OTP in ' + time;
    setTimeout(tick, 1000);
  }
  tick();
}

document.addEventListener('DOMContentLoaded', () => {
  function init() {
    document.querySelectorAll('.resend-code[data-wait]').forEach(button => {
      otpCountdown(button, button.dataset.wait);
      delete button.dataset.wait;
    });
  }
  init();
  const admin = document.getElementById('adminMain');
  if (admin) new MutationObserver(init).observe(admin, {childList: true});
});
