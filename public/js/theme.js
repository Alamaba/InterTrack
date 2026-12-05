// Chargé avant l'affichage : évite un flash clair en mode sombre.
(function () {
    var saved = null;
    try { saved = localStorage.getItem('theme'); } catch (e) {}
    document.documentElement.dataset.theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    var entry = window.performance && performance.getEntriesByType('navigation')[0];
    if (!entry || entry.type !== 'reload') document.documentElement.classList.add('animate');
    // Boutons des pages d'erreur
    document.addEventListener('click', function (event) {
        if (!event.target.closest) return;
        if (event.target.closest('[data-back]')) history.back();
        if (event.target.closest('[data-reload]')) location.reload();
    });
})();
