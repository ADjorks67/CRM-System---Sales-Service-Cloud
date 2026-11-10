(() => {
    const header = document.querySelector('[data-welcome-header]');
    const toggle = document.querySelector('[data-nav-toggle]');
    const nav = document.querySelector('[data-welcome-nav]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const setNavOpen = (open) => {
        if (! toggle || ! nav) {
            return;
        }
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        nav.classList.toggle('is-open', open);
        document.body.classList.toggle('nav-open', open);
    };

    toggle?.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        setNavOpen(open);
        if (open) {
            nav.querySelector('a')?.focus();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setNavOpen(false);
        }
    });

    nav?.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => setNavOpen(false));
    });

    document.querySelectorAll('a[href^="#"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const id = link.getAttribute('href')?.slice(1);
            if (! id) {
                return;
            }
            const target = document.getElementById(id);
            if (! target) {
                return;
            }
            event.preventDefault();
            const headerOffset = header?.offsetHeight ?? 0;
            const top = target.getBoundingClientRect().top + window.scrollY - headerOffset - 8;
            window.scrollTo({
                top,
                behavior: reduceMotion ? 'auto' : 'smooth',
            });
            history.replaceState(null, '', `#${id}`);
        });
    });

    const nodes = document.querySelectorAll('[data-reveal]');
    if (nodes.length === 0 || ! ('IntersectionObserver' in window) || reduceMotion) {
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15 });

    nodes.forEach((node) => observer.observe(node));
})();
