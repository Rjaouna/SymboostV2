import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['card', 'status', 'more'];

    locate() {
        if (!navigator.geolocation) { this.statusTarget.textContent = 'Localisation indisponible.'; return; }
        this.statusTarget.textContent = 'Localisation en cours…';
        navigator.geolocation.getCurrentPosition(({coords}) => {
            const radians = n => n * Math.PI / 180;
            const ranked = this.cardTargets.map((card, index) => {
                const lat = Number(card.dataset.lat), lon = Number(card.dataset.lon);
                let distance = Infinity;
                if (card.dataset.lat !== '' && card.dataset.lon !== '' && Math.abs(lat) <= 90 && Math.abs(lon) <= 180) {
                    const a = Math.sin(radians(lat - coords.latitude) / 2) ** 2 +
                        Math.cos(radians(coords.latitude)) * Math.cos(radians(lat)) * Math.sin(radians(lon - coords.longitude) / 2) ** 2;
                    distance = 6371 * 2 * Math.asin(Math.sqrt(Math.min(1, a)));
                    card.querySelector('[data-distance]').textContent = distance.toLocaleString('fr-FR', {maximumFractionDigits: 2}) + ' km à vol d’oiseau';
                }
                return {card, distance, index};
            }).sort((a, b) => a.distance - b.distance || a.index - b.index);
            if (!ranked.length || !Number.isFinite(ranked[0].distance)) {
                this.statusTarget.textContent = 'Aucune position client disponible. Toutes les commandes restent affichées.';
                return;
            }
            ranked.forEach(({card}, index) => {
                this.moreTarget.before(card);
                card.hidden = index !== 0;
            });
            this.moreTarget.hidden = ranked.length < 2;
            this.statusTarget.textContent = 'Commande du client le plus proche.';
        }, () => {
            this.statusTarget.textContent = 'Localisation indisponible. Toutes les commandes restent accessibles.';
            this.cardTargets.forEach(card => { card.hidden = false; });
            this.moreTarget.hidden = true;
        }, {enableHighAccuracy: false, timeout: 10000, maximumAge: 30000});
    }

    showAll() {
        this.cardTargets.forEach(card => { card.hidden = false; });
        this.moreTarget.hidden = true;
    }
}
