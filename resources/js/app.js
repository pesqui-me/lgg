// Dernière action de la personne (clic, touche, défilement) : sert au verrouillage
// automatique du poste d'accueil partagé. Les rafraîchissements automatiques n'en sont pas.
let lastInput = Date.now();
for (const type of ['pointerdown', 'keydown', 'wheel', 'touchstart']) {
    window.addEventListener(type, () => { lastInput = Date.now(); }, { passive: true, capture: true });
}
window.ngIdleSeconds = () => Math.floor((Date.now() - lastInput) / 1000);

// Chaque requête Livewire dit au serveur depuis combien de secondes la personne n'a rien fait.
const sendIdle = () => window.Livewire.hook('request', ({ options }) => {
    options.headers = { ...(options.headers || {}), 'X-Ng-Idle': String(window.ngIdleSeconds()) };
});
if (window.Livewire) {
    sendIdle();
} else {
    document.addEventListener('livewire:init', sendIdle);
}

// Touche de commande affichée dans les raccourcis : ⌘ sur Mac, iPhone et iPad, Ctrl ailleurs.
const isApple = /Mac|iPhone|iPad|iPod/.test(navigator.userAgentData?.platform || navigator.platform || navigator.userAgent);
window.ngModKey = () => (isApple ? '⌘' : 'Ctrl');
