const menu = document.querySelector('.menu-toggle');
const navigation = document.querySelector('#navigation');
const closeMenu = () => { navigation.classList.remove('open'); menu.setAttribute('aria-expanded', 'false'); };
menu.addEventListener('click', () => { const open = navigation.classList.toggle('open'); menu.setAttribute('aria-expanded', String(open)); });
navigation.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
document.addEventListener('keydown', event => { if (event.key === 'Escape' && navigation.classList.contains('open')) { closeMenu(); menu.focus(); } });
const tabs = [...document.querySelectorAll('[role="tab"]')];
function selectTab(selected) { tabs.forEach(tab => { const active = tab === selected; tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1; document.getElementById(tab.getAttribute('aria-controls')).hidden = !active; }); }
tabs.forEach((tab, index) => { tab.addEventListener('click', () => selectTab(tab)); tab.addEventListener('keydown', event => { let target; if (event.key === 'ArrowRight') target = tabs[(index + 1) % tabs.length]; if (event.key === 'ArrowLeft') target = tabs[(index - 1 + tabs.length) % tabs.length]; if (event.key === 'Home') target = tabs[0]; if (event.key === 'End') target = tabs[tabs.length - 1]; if (target) { event.preventDefault(); selectTab(target); target.focus(); } }); });

const contactForm = document.querySelector('#contact-form');
if (contactForm) {
    contactForm.hidden = false;
    contactForm.addEventListener('submit', event => {
        event.preventDefault();
        if (!contactForm.reportValidity()) return;
        const data = new FormData(contactForm);
        const recipient = contactForm.querySelector('[name="recipient"]');
        if (!Array.from(recipient.options).some(option => option.value === data.get('recipient'))) return;
        const message = [
            'Hello Fastnet team,', '',
            `Name: ${data.get('name').trim()}`,
            `Email: ${data.get('email').trim()}`,
            ...(data.get('phone').trim() ? [`Phone: ${data.get('phone').trim()}`] : []),
            `Interest: ${data.get('interest')}`, '',
            data.get('message').trim(),
        ].join('\n');
        window.location.assign(`https://wa.me/${data.get('recipient')}?text=${encodeURIComponent(message)}`);
    });
}
