// The site works without this file, except for the application form, staff queue, and service search.
const toggle = (button, panel, open) => {
    button.setAttribute('aria-expanded', open);
    panel.hidden = !open;
};

document.addEventListener('click', (event) => {
    const mega = document.querySelector('.mega');
    const megaButton = document.querySelector('.megabtn');
    if (event.target.closest('.megabtn')) {
        toggle(megaButton, mega, mega.hidden);
    } else if (mega && !mega.hidden && !event.target.closest('.mega')) {
        toggle(megaButton, mega, false);
    }

    const burger = event.target.closest('.burger');
    if (burger) {
        burger.setAttribute('aria-expanded', document.querySelector('.top .nav').classList.toggle('open'));
    }
    if (event.target.closest('[data-print]')) window.print();

    const locate = event.target.closest('[data-locate]');
    if (locate) {
        const status = document.querySelector('[data-locate-status]');
        const component = window.Livewire.find(locate.closest('[wire\\:id]').getAttribute('wire:id'));
        const failed = () => { status.textContent = 'We could not get your location. The barangay and landmark are enough.'; };
        if (!navigator.geolocation) return failed();
        status.textContent = 'Getting your location…';
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            component.set('latitude', Number(coords.latitude.toFixed(6)), false);
            component.set('longitude', Number(coords.longitude.toFixed(6)));
        }, failed, { timeout: 10000, enableHighAccuracy: true });
    }
});

document.addEventListener('keydown', (event) => {
    const mega = document.querySelector('.mega');
    if (event.key === 'Escape' && mega && !mega.hidden) {
        const button = document.querySelector('.megabtn');
        toggle(button, mega, false);
        button.focus();
    }
});

// Stops a double tap from sending a plain form twice.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented || event.target.method !== 'post') return;
    if (event.target.dataset.sent) return event.preventDefault();
    event.target.dataset.sent = '1';
});
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach((f) => delete f.dataset.sent));

document.addEventListener('livewire:init', () => {
    window.Livewire.on('step-changed', () => requestAnimationFrame(() => {
        window.scrollTo(0, 0);
        document.querySelector('[data-step-title]')?.focus({ preventScroll: true });
    }));
});

document.querySelector('.err')?.closest('.field, fieldset, .chk')?.querySelector('input, select, textarea')?.focus();
