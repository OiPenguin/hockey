/* Hockey-app – Hoved-JavaScript */
/* Håndterer dra/slipp for rekke-editoren + touch-støtte */

'use strict';

// ─── Dra/slipp-system ─────────────────────────────────────────────────────────

const DragDrop = {
    dragSrc: null,  // element som dras
    dragFra: null,  // forelder-container elementet dras fra

    init() {
        document.addEventListener('dragstart', this._onDragStart.bind(this));
        document.addEventListener('dragend',   this._onDragEnd.bind(this));
        document.addEventListener('dragover',  this._onDragOver.bind(this));
        document.addEventListener('dragleave', this._onDragLeave.bind(this));
        document.addEventListener('drop',      this._onDrop.bind(this));
        this._initTouch();
    },

    _onDragStart(e) {
        const brikke = e.target.closest('[data-spiller-id]');
        if (!brikke) return;
        this.dragSrc = brikke;
        this.dragFra = brikke.parentElement;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', brikke.dataset.spillerId);
        setTimeout(() => brikke.classList.add('drar'), 0);
    },

    _onDragEnd(e) {
        const brikke = e.target.closest('[data-spiller-id]');
        if (brikke) brikke.classList.remove('drar');
        document.querySelectorAll('.dra-over').forEach(el => el.classList.remove('dra-over'));
        this.dragSrc = null;
        this.dragFra = null;
    },

    _onDragOver(e) {
        const slot = e.target.closest('.posisjon-slot, .ventesone__liste');
        if (!slot || !this.dragSrc) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        document.querySelectorAll('.dra-over').forEach(el => el.classList.remove('dra-over'));
        slot.classList.add('dra-over');
    },

    _onDragLeave(e) {
        const slot = e.target.closest('.posisjon-slot, .ventesone__liste');
        if (slot) slot.classList.remove('dra-over');
    },

    _onDrop(e) {
        const slot = e.target.closest('.posisjon-slot, .ventesone__liste');
        if (!slot || !this.dragSrc) return;
        e.preventDefault();
        slot.classList.remove('dra-over');

        const spillerId    = e.dataTransfer.getData('text/plain');
        const fraContainer = this.dragSrc.parentElement;

        // Finn eventuell eksisterende brikke i destinasjonsslotten
        const eksBrikke = slot.querySelector('[data-spiller-id]');

        if (eksBrikke && eksBrikke !== this.dragSrc) {
            // Bytt plass
            fraContainer.appendChild(eksBrikke);
        }

        slot.appendChild(this.dragSrc);
        oppdaterSlotKlasse(slot);
        if (fraContainer !== slot) oppdaterSlotKlasse(fraContainer);

        // Oppdater skjulte input-felter
        oppdaterInputFelter();
    },

    // ─── Touch-støtte (mobil/nettbrett) ───────────────────────────────────────

    _touchItem:    null,
    _touchKlone:   null,
    _touchOffsetX: 0,
    _touchOffsetY: 0,

    _initTouch() {
        document.addEventListener('touchstart',  this._onTouchStart.bind(this),  { passive: false });
        document.addEventListener('touchmove',   this._onTouchMove.bind(this),   { passive: false });
        document.addEventListener('touchend',    this._onTouchEnd.bind(this),    { passive: false });
    },

    _onTouchStart(e) {
        const brikke = e.target.closest('[data-spiller-id]');
        if (!brikke) return;
        const touch = e.touches[0];
        const rect  = brikke.getBoundingClientRect();
        this._touchItem    = brikke;
        this._touchOffsetX = touch.clientX - rect.left;
        this._touchOffsetY = touch.clientY - rect.top;

        // Lag klon for visuell tilbakemelding
        this._touchKlone = brikke.cloneNode(true);
        this._touchKlone.style.cssText = `
            position: fixed; pointer-events: none; z-index: 9999;
            opacity: 0.85; transform: scale(1.05);
            width: ${rect.width}px; left: ${touch.clientX - this._touchOffsetX}px;
            top: ${touch.clientY - this._touchOffsetY}px;
        `;
        document.body.appendChild(this._touchKlone);
        brikke.style.opacity = '0.3';
        e.preventDefault();
    },

    _onTouchMove(e) {
        if (!this._touchItem || !this._touchKlone) return;
        const touch = e.touches[0];
        this._touchKlone.style.left = (touch.clientX - this._touchOffsetX) + 'px';
        this._touchKlone.style.top  = (touch.clientY - this._touchOffsetY) + 'px';

        // Marker mål-slot
        this._touchKlone.style.display = 'none';
        const el = document.elementFromPoint(touch.clientX, touch.clientY);
        this._touchKlone.style.display = '';
        const slot = el && el.closest('.posisjon-slot, .ventesone__liste');
        document.querySelectorAll('.dra-over').forEach(x => x.classList.remove('dra-over'));
        if (slot) slot.classList.add('dra-over');
        e.preventDefault();
    },

    _onTouchEnd(e) {
        if (!this._touchItem) return;
        const touch = e.changedTouches[0];

        // Fjern klon
        if (this._touchKlone) { this._touchKlone.remove(); this._touchKlone = null; }
        this._touchItem.style.opacity = '';

        // Finn mål
        this._touchItem.style.display = 'none';
        const el = document.elementFromPoint(touch.clientX, touch.clientY);
        this._touchItem.style.display = '';

        const slot = el && el.closest('.posisjon-slot, .ventesone__liste');
        document.querySelectorAll('.dra-over').forEach(x => x.classList.remove('dra-over'));

        if (slot) {
            const fraContainer = this._touchItem.parentElement;
            const eksBrikke    = slot.querySelector('[data-spiller-id]');
            if (eksBrikke && eksBrikke !== this._touchItem) {
                fraContainer.appendChild(eksBrikke);
            }
            slot.appendChild(this._touchItem);
            oppdaterSlotKlasse(slot);
            if (fraContainer !== slot) oppdaterSlotKlasse(fraContainer);
            oppdaterInputFelter();
        }

        this._touchItem = null;
        e.preventDefault();
    }
};

// ─── Hjelpefunksjoner for rekke-editor ───────────────────────────────────────

function oppdaterSlotKlasse(container) {
    if (!container) return;
    const harBrikke = !!container.querySelector('[data-spiller-id]');
    container.classList.toggle('har-spiller', harBrikke);
}

function oppdaterInputFelter() {
    // Finn alle posisjon-slots og synkroniser skjulte input-felter
    document.querySelectorAll('.posisjon-slot[data-posisjon]').forEach(slot => {
        const inputNavn = slot.dataset.inputnavn;
        if (!inputNavn) return;
        const input     = document.querySelector(`input[name="${inputNavn}"]`);
        if (!input) return;
        const brikke    = slot.querySelector('[data-spiller-id]');
        input.value = brikke ? brikke.dataset.spillerId : '';
    });

    // Ventesone
    const ventesone = document.querySelector('.ventesone__liste');
    if (ventesone) {
        const ventesoneInput = document.querySelector('input[name="ventesone_spillere"]');
        if (ventesoneInput) {
            const ids = [...ventesone.querySelectorAll('[data-spiller-id]')].map(b => b.dataset.spillerId);
            ventesoneInput.value = ids.join(',');
        }
    }
}

// ─── Kopier rekker til utklippstavle ─────────────────────────────────────────

function kopierRekker() {
    const tekst = document.getElementById('rekke-tekst-output');
    if (!tekst) return;
    navigator.clipboard.writeText(tekst.textContent).then(() => {
        const knapp = document.querySelector('[data-kopier-knapp]');
        if (knapp) {
            const original = knapp.textContent;
            knapp.textContent = 'Kopiert!';
            setTimeout(() => { knapp.textContent = original; }, 2000);
        }
    }).catch(() => {
        // Fallback
        const range = document.createRange();
        range.selectNode(tekst);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        document.execCommand('copy');
        window.getSelection().removeAllRanges();
    });
}

// ─── Auto-forslag på visningsnavn ────────────────────────────────────────────

function initVisningsnavnForslag() {
    const fornavn    = document.getElementById('fornavn');
    const etternavn  = document.getElementById('etternavn');
    const visningsnavn = document.getElementById('visningsnavn');
    if (!fornavn || !etternavn || !visningsnavn) return;

    const oppdater = () => {
        if (visningsnavn.dataset.manueltEndret === '1') return;
        const fn = fornavn.value.trim();
        const en = etternavn.value.trim();
        if (fn && en) {
            visningsnavn.value = fn + ' ' + en.charAt(0).toUpperCase() + '.';
        }
    };

    fornavn.addEventListener('input', oppdater);
    etternavn.addEventListener('input', oppdater);
    visningsnavn.addEventListener('input', () => {
        visningsnavn.dataset.manueltEndret = '1';
    });
}

// ─── Bekreft sletting ────────────────────────────────────────────────────────

function initSlettBekreftelse() {
    document.querySelectorAll('[data-slett-bekreft]').forEach(el => {
        el.addEventListener('click', e => {
            const melding = el.dataset.slettBekreft || 'Er du sikker?';
            if (!confirm(melding)) e.preventDefault();
        });
    });
}

// ─── Vis/skjul passord ───────────────────────────────────────────────────────

function initVisPassord() {
    document.addEventListener('click', function(e) {
        const knapp = e.target.closest('.vis-passord-knapp');
        if (!knapp) return;
        const felt = document.getElementById(knapp.dataset.felt);
        if (!felt) return;
        const erPassord = felt.type === 'password';
        felt.type = erPassord ? 'text' : 'password';
        knapp.classList.toggle('aktiv', erPassord);
        knapp.setAttribute('aria-label', erPassord ? 'Skjul passord' : 'Vis passord');
    });
}

// ─── Mobilmeny (skuff fra venstre) ───────────────────────────────────────────

function initMobilmeny() {
    const knapp     = document.getElementById('mobilmeny-knapp');
    const meny      = document.getElementById('mobilmeny');
    const bakgrunn  = document.getElementById('mobilmeny-bakgrunn');
    const lukkKnapp = document.getElementById('mobilmeny-lukk');
    if (!knapp || !meny) return;

    const sett = aapen => {
        meny.classList.toggle('aktiv', aapen);
        knapp.classList.toggle('aktiv', aapen);
        document.body.classList.toggle('skuff-aapen', aapen);
        if (bakgrunn) bakgrunn.hidden = !aapen;
        knapp.setAttribute('aria-expanded', aapen ? 'true' : 'false');
        meny.setAttribute('aria-hidden',    aapen ? 'false' : 'true');
        if (aapen) {
            const aktiv = meny.querySelector('a.aktiv');
            if (aktiv) aktiv.scrollIntoView({ block: 'center' });
        }
    };

    knapp.addEventListener('click', e => {
        e.stopPropagation();
        sett(!meny.classList.contains('aktiv'));
    });
    if (lukkKnapp) lukkKnapp.addEventListener('click', () => sett(false));
    if (bakgrunn)  bakgrunn.addEventListener('click', () => sett(false));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') sett(false); });
    // Lukk hvis skjermen blir bred (f.eks. nettbrett snus)
    window.matchMedia('(max-width: 768px)').addEventListener('change', e => { if (!e.matches) sett(false); });
}

// ─── Tabeller som kort på mobil ──────────────────────────────────────────────
// Kopierer kolonneoverskriften inn i hver celle (data-etikett), slik at
// mobil.css kan vise hver rad som et kort med «Etikett: verdi».

function initTabellEtiketter() {
    document.querySelectorAll('table.tabell').forEach(tabell => {
        const overskrifter = Array.from(tabell.querySelectorAll('thead th')).map(th => th.textContent.trim());
        if (!overskrifter.length) return;
        tabell.querySelectorAll('tbody tr').forEach(rad => {
            let kol = 0;
            Array.from(rad.children).forEach(celle => {
                const etikett = overskrifter[kol] || '';
                if (etikett && !celle.hasAttribute('data-etikett')) celle.setAttribute('data-etikett', etikett);
                kol += parseInt(celle.getAttribute('colspan') || '1', 10);
            });
        });
    });
}

// ─── Bildelightbox ───────────────────────────────────────────────────────────

function initBildeLightbox() {
    let lb = document.getElementById('bilde-lightbox');
    if (!lb) {
        lb = document.createElement('div');
        lb.id = 'bilde-lightbox';
        lb.innerHTML = '<img src="" alt="Spillerbilde">';
        document.body.appendChild(lb);
    }
    const img = lb.querySelector('img');
    document.addEventListener('click', e => {
        const kilde = e.target.closest('[data-lightbox]');
        if (!kilde) return;
        img.src = kilde.dataset.lightbox;
        lb.classList.add('aktiv');
    });
    lb.addEventListener('click', () => lb.classList.remove('aktiv'));
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') lb.classList.remove('aktiv');
    });
}

// ─── Init ─────────────────────────────────────────────────────────────────────

document.addEventListener('DOMContentLoaded', () => {
    if (document.querySelector('.rekke-wrapper, .ventesone__liste')) {
        DragDrop.init();
        document.querySelectorAll('.posisjon-slot, .ventesone__liste').forEach(oppdaterSlotKlasse);
    }

    document.querySelectorAll('[data-kopier-knapp]').forEach(k => k.addEventListener('click', kopierRekker));

    initVisningsnavnForslag();
    initSlettBekreftelse();
    initVisPassord();
    initMobilmeny();
    initTabellEtiketter();
    initBildeLightbox();
});
