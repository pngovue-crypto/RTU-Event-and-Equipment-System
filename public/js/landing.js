const menuToggle = document.querySelector('.menu-toggle');
const navigationMenu = document.querySelector('#primary-menu');

if (menuToggle && navigationMenu) {
    const closeMenu = () => {
        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Open navigation menu');
        navigationMenu.classList.remove('is-open');
    };

    menuToggle.addEventListener('click', () => {
        const isOpen = menuToggle.getAttribute('aria-expanded') === 'true';

        menuToggle.setAttribute('aria-expanded', String(! isOpen));
        menuToggle.setAttribute('aria-label', isOpen ? 'Open navigation menu' : 'Close navigation menu');
        navigationMenu.classList.toggle('is-open', ! isOpen);
    });

    navigationMenu.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', closeMenu);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu();
            menuToggle.focus();
        }
    });
}

const carouselTrack = document.querySelector('[data-event-track]');
const previousButton = document.querySelector('[data-carousel-prev]');
const nextButton = document.querySelector('[data-carousel-next]');
const progressBar = document.querySelector('[data-carousel-progress]');

if (carouselTrack && previousButton && nextButton) {
    const pagination = document.querySelector('[data-carousel-pagination]');
    let autoplayTimer = null;

    const getCardWidth = () => {
        const firstCard = carouselTrack.querySelector('.event-card');

        if (! firstCard) {
            return 0;
        }

        const styles = window.getComputedStyle(carouselTrack);
        return firstCard.getBoundingClientRect().width + (Number.parseFloat(styles.columnGap) || 0);
    };

    const getCardCount = () => carouselTrack.querySelectorAll('.event-card').length;

    const getActivePage = () => {
        const cardWidth = getCardWidth();
        return cardWidth > 0 ? Math.round(carouselTrack.scrollLeft / cardWidth) : 0;
    };

    const renderPagination = () => {
        if (! pagination) {
            return;
        }

        const visibleCount = Math.max(1, Math.ceil(carouselTrack.clientWidth / getCardWidth()));
        const pageCount = Math.max(1, getCardCount() - visibleCount + 1);
        const activePage = Math.min(getActivePage(), pageCount - 1);

        pagination.replaceChildren();

        for (let index = 0; index < pageCount; index += 1) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = index === activePage ? 'is-active' : '';
            button.setAttribute('aria-label', `Go to event page ${index + 1}`);
            button.addEventListener('click', () => {
                carouselTrack.scrollTo({
                    left: index * getCardWidth(),
                    behavior: 'smooth',
                });
            });
            pagination.appendChild(button);
        }
    };

    const updateCarousel = () => {
        const maxScroll = carouselTrack.scrollWidth - carouselTrack.clientWidth;
        const currentScroll = carouselTrack.scrollLeft;
        const isAtStart = currentScroll <= 2;
        const isAtEnd = currentScroll >= maxScroll - 2;

        previousButton.disabled = isAtStart;
        nextButton.disabled = isAtEnd;

        if (progressBar) {
            const visibleRatio = carouselTrack.clientWidth / carouselTrack.scrollWidth;
            const progress = maxScroll > 0 ? currentScroll / maxScroll : 0;

            progressBar.style.width = `${visibleRatio * 100}%`;
            progressBar.style.marginLeft = `${progress * (100 - visibleRatio * 100)}%`;
        }

        renderPagination();
    };

    const scrollCarousel = (direction) => {
        const firstCard = carouselTrack.querySelector('.event-card');

        if (! firstCard) {
            return;
        }

        const styles = window.getComputedStyle(carouselTrack);
        const gap = Number.parseFloat(styles.columnGap) || 0;

        carouselTrack.scrollBy({
            left: direction * (firstCard.getBoundingClientRect().width + gap),
            behavior: 'smooth',
        });
    };

    previousButton.addEventListener('click', () => scrollCarousel(-1));
    nextButton.addEventListener('click', () => scrollCarousel(1));
    carouselTrack.addEventListener('scroll', updateCarousel, { passive: true });
    window.addEventListener('resize', updateCarousel);
    updateCarousel();

    if (getCardCount() > 1 && ! window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        autoplayTimer = window.setInterval(() => {
            if (nextButton.disabled) {
                carouselTrack.scrollTo({ left: 0, behavior: 'smooth' });
            } else {
                scrollCarousel(1);
            }
        }, 5500);

        carouselTrack.addEventListener('pointerenter', () => window.clearInterval(autoplayTimer));
        carouselTrack.addEventListener('pointerleave', () => {
            autoplayTimer = window.setInterval(() => {
                if (nextButton.disabled) {
                    carouselTrack.scrollTo({ left: 0, behavior: 'smooth' });
                } else {
                    scrollCarousel(1);
                }
            }, 5500);
        });
    }
}
