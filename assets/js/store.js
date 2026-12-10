
document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('smMobileToggle');
    const nav = document.getElementById('smStoreNav');

    if (!toggle || !nav) return;

    toggle.addEventListener('click', function () {
        const opened = nav.classList.toggle('open');
        toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
        toggle.textContent = opened ? '×' : '☰';
    });
});