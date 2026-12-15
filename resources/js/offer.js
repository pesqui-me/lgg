// Assistant d'offre : l'équivalent par mois (abonnement) ou par séance (carnet) se recalcule à
// chaque chiffre tapé, sans attendre le serveur. Le serveur refait le même calcul à chaque rendu :
// ici, ce n'est que l'affichage immédiat.

window.ngOfferPrices = ({ locale = 'fr', currency = 'XOF', digits = 0, perMonth = ':amount', perSession = ':amount' } = {}) => {
    const money = new Intl.NumberFormat(locale, {
        style: 'currency',
        currency,
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });
    const read = (value) => {
        const clean = String(value ?? '').replace(/[\s  ]/g, '').replace(',', '.');
        if (clean === '' || !/^\d+(\.\d+)?$/.test(clean)) {
            return null;
        }
        return Number(clean);
    };
    const round = (value) => Math.round(value * 10 ** digits) / 10 ** digits;

    return {
        recalc() {
            const inputs = [...this.$root.querySelectorAll('input[data-first-col]')];
            const base = inputs.find((input) => input.dataset.months === '1' && !input.disabled);
            const oneMonth = base ? read(base.value) : null;

            for (const input of inputs) {
                const out = this.$root.querySelector(`[data-per="${input.dataset.row}"]`);
                if (!out) {
                    continue;
                }
                const price = read(input.value);
                const months = Number(input.dataset.months || 0);
                const sessions = Number(input.dataset.sessions || 0);
                let text = '';
                if (price !== null && months > 1) {
                    const monthly = round(price / months);
                    text = perMonth.replace(':amount', money.format(monthly));
                    if (oneMonth && monthly < oneMonth) {
                        text += ` · −${Math.round((1 - monthly / oneMonth) * 100)} %`;
                    }
                } else if (price !== null && sessions > 1) {
                    text = perSession.replace(':amount', money.format(round(price / sessions)));
                }
                out.textContent = text;
            }
        },
    };
};
