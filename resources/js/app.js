/**
 * DevFolio client behaviour.
 *
 * Deliberately small. Everything here is progressive enhancement: the site is
 * fully functional with JavaScript disabled, and each block below degrades to
 * a working experience rather than a broken one.
 *
 * Livewire swaps page bodies without a full reload, so every document-level
 * listener and observer is bound to a per-navigation AbortController that is
 * torn down cleanly before the next page mounts.
 */

let pageAbort = null;
const activeObservers = [];

function teardown() {
    if (pageAbort) {
        pageAbort.abort();
        pageAbort = null;
    }

    while (activeObservers.length > 0) {
        activeObservers.pop()?.disconnect();
    }
}

/**
 * Reading progress.
 *
 * Writes a 0–1 ratio into `--progress` on a rAF-throttled scroll listener so
 * the compositor handles the bar transform.
 */
function initReadingProgress(signal) {
    const bar = document.querySelector('[data-reading-progress]');

    if (! bar) {
        return;
    }

    const targetSelector = bar.dataset.progressTarget || '[data-reading-target]';

    let ticking = false;

    const update = () => {
        ticking = false;

        const article = document.querySelector(targetSelector);

        if (! article) {
            return;
        }

        const rect = article.getBoundingClientRect();
        const viewport = window.innerHeight;
        const scrollable = rect.height - viewport;

        const ratio = scrollable <= 0
            ? 1
            : Math.min(1, Math.max(0, -rect.top / scrollable));

        bar.style.setProperty('--progress', ratio.toFixed(4));
        bar.setAttribute('aria-valuenow', String(Math.round(ratio * 100)));
    };

    const onScroll = () => {
        if (ticking) {
            return;
        }

        ticking = true;
        window.requestAnimationFrame(update);
    };

    window.addEventListener('scroll', onScroll, { passive: true, signal });
    window.addEventListener('resize', onScroll, { passive: true, signal });

    update();
}

/**
 * Table-of-contents highlighting across all `[data-toc]` instances (desktop
 * sticky rail and mobile collapsible outline alike).
 */
function initTableOfContents(signal) {
    const tocs = Array.from(document.querySelectorAll('[data-toc]'));

    if (tocs.length === 0) {
        return;
    }

    const allLinks = tocs.flatMap((toc) => Array.from(toc.querySelectorAll('[data-toc-target]')));

    if (allLinks.length === 0) {
        return;
    }

    const seenIds = new Set();
    const headings = [];

    allLinks.forEach((link) => {
        const id = link.dataset.tocTarget;

        if (! id || seenIds.has(id)) {
            return;
        }

        const heading = document.getElementById(id);

        if (heading) {
            seenIds.add(id);
            headings.push(heading);
        }
    });

    if (headings.length === 0) {
        return;
    }

    const setActive = (id) => {
        allLinks.forEach((link) => {
            const isActive = link.dataset.tocTarget === id;
            link.dataset.active = isActive ? 'true' : 'false';

            if (isActive) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    };

    const visible = new Set();

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    visible.add(entry.target.id);
                } else {
                    visible.delete(entry.target.id);
                }
            });

            if (visible.size === 0) {
                return;
            }

            const topmost = headings.find((heading) => visible.has(heading.id));

            if (topmost) {
                setActive(topmost.id);
            }
        },
        {
            rootMargin: '-96px 0px -60% 0px',
            threshold: 0,
        },
    );

    headings.forEach((heading) => observer.observe(heading));
    activeObservers.push(observer);

    tocs.forEach((toc) => {
        if (! toc.hasAttribute('data-toc-reveal')) {
            return;
        }

        let revealTicking = false;

        const updateReveal = () => {
            const first = headings[0];
            const past = ! first || first.getBoundingClientRect().bottom < 96;

            toc.dataset.visible = past ? 'true' : 'false';
            revealTicking = false;
        };

        window.addEventListener('scroll', () => {
            if (revealTicking) {
                return;
            }

            revealTicking = true;
            window.requestAnimationFrame(updateReveal);
        }, { passive: true, signal });

        updateReveal();
    });
}

/**
 * Reveal-on-scroll — reveal once and stay visible.
 *
 * Content that a reader has scrolled past should never fade back to invisible
 * when scrolling back up.
 */
function initReveal() {
    const targets = document.querySelectorAll('[data-reveal]');

    if (targets.length === 0) {
        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        targets.forEach((el) => el.setAttribute('data-visible', 'true'));

        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.setAttribute('data-visible', 'true');
                    observer.unobserve(entry.target);
                }
            });
        },
        {
            rootMargin: '0px 0px -40px 0px',
            threshold: 0,
        },
    );

    targets.forEach((el) => {
        if (el.getBoundingClientRect().top < window.innerHeight) {
            el.setAttribute('data-visible', 'true');
        } else {
            observer.observe(el);
        }
    });

    activeObservers.push(observer);
}

/**
 * Code block copy buttons.
 *
 * Adds a copy affordance to every fenced code block in an article.
 */
function initCodeCopy() {
    const blocks = document.querySelectorAll('.prose-editorial pre:not([data-copy-ready])');

    if (blocks.length === 0) {
        return;
    }

    blocks.forEach((block) => {
        const code = block.querySelector('code');

        if (! code) {
            return;
        }

        block.dataset.copyReady = 'true';
        block.classList.add('group/code');

        const button = document.createElement('button');
        button.type = 'button';
        button.className =
            'absolute left-3 top-2.5 rounded-xs border border-ink-200 bg-white px-2 py-0.5 font-mono text-2xs text-ink-600 opacity-0 transition-opacity hover:text-ink-900 focus-visible:opacity-100 group-hover/code:opacity-100 dark:border-ink-700 dark:bg-ink-900 dark:text-ink-300 dark:hover:text-ink-50';
        button.textContent = 'copy';
        button.setAttribute('aria-label', 'Copy code to clipboard');

        button.addEventListener('click', async () => {
            const text = code.textContent ?? '';

            try {
                await navigator.clipboard.writeText(text);
                button.textContent = 'copied';
            } catch {
                const range = document.createRange();
                range.selectNodeContents(code);

                const selection = window.getSelection();
                selection?.removeAllRanges();
                selection?.addRange(range);

                button.textContent = 'select';
            }

            window.setTimeout(() => {
                button.textContent = 'copy';
            }, 2200);
        });

        block.appendChild(button);
    });
}

/**
 * Tactile micro-perspective tilt for `[data-depth-card]` surfaces.
 *
 * Clamped to ±2.5° on fine pointers with motion enabled; degrades silently on
 * touch screens and under `prefers-reduced-motion: reduce`.
 */
function initDepthCards(signal) {
    if (! window.matchMedia('(pointer: fine) and (prefers-reduced-motion: no-preference)').matches) {
        return;
    }

    const cards = document.querySelectorAll('[data-depth-card]');

    if (cards.length === 0) {
        return;
    }

    const MAX_TILT = 2.5;

    cards.forEach((card) => {
        let frame = 0;

        const reset = () => {
            if (frame) {
                window.cancelAnimationFrame(frame);
                frame = 0;
            }

            card.style.setProperty('--rx', '0deg');
            card.style.setProperty('--ry', '0deg');
            card.removeAttribute('data-depth-active');
        };

        card.addEventListener('pointermove', (event) => {
            if (event.pointerType !== 'mouse') {
                return;
            }

            if (frame) {
                return;
            }

            frame = window.requestAnimationFrame(() => {
                frame = 0;
                const rect = card.getBoundingClientRect();

                if (rect.width === 0 || rect.height === 0) {
                    return;
                }

                const xRatio = ((event.clientX - rect.left) / rect.width) * 2 - 1;
                const yRatio = ((event.clientY - rect.top) / rect.height) * 2 - 1;
                const ry = Math.max(-MAX_TILT, Math.min(MAX_TILT, xRatio * MAX_TILT));
                const rx = Math.max(-MAX_TILT, Math.min(MAX_TILT, -yRatio * MAX_TILT));

                card.style.setProperty('--rx', `${rx.toFixed(2)}deg`);
                card.style.setProperty('--ry', `${ry.toFixed(2)}deg`);
                card.setAttribute('data-depth-active', 'true');
            });
        }, { passive: true, signal });

        card.addEventListener('pointerleave', reset, { passive: true, signal });
        card.addEventListener('pointercancel', reset, { passive: true, signal });
    });
}

/**
 * Boot on initial page load and every Livewire navigation.
 */
function boot() {
    teardown();
    pageAbort = new AbortController();

    const { signal } = pageAbort;

    initReadingProgress(signal);
    initTableOfContents(signal);
    initReveal();
    initCodeCopy();
    initDepthCards(signal);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

document.addEventListener('livewire:navigating', () => {
    document.documentElement.classList.remove('overflow-hidden');
    teardown();
});

document.addEventListener('livewire:navigated', boot);
