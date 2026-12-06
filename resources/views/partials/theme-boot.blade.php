{{--
    The theme controller's boot script.

    Runs inline in the head, immediately after Flux's own appearance script,
    and must complete before first paint — that is the whole reason it is
    inline rather than bundled. Three jobs:

      1. Dark is the product default. Flux resolves a missing preference to
         the OS setting; this script fills the missing preference with
         `dark` first, so a visitor who has never chosen gets dark on every
         surface regardless of their OS. A stored choice always wins.

      2. Applies the class right now. Flux's script has already run by the
         time this one executes, and for an unset preference it applied the
         OS value — which may be light. Re-deriving the class from the
         (now-filled) preference removes that brief light flash before the
         Flux store finishes booting at the end of the body.

      3. Publishes `window.DevFolioTheme`, the small helper the toggles use
         for the three things that are not Flux's job: keeping the
         `theme-color` meta (mobile browser chrome) in sync, running the
         short colour cross-fade while the theme flips, and persisting plus
         applying the accent colour the header's picker chooses.

    The appearance *state* itself stays with Flux: the stored key is Flux's
    own `flux.appearance`, and switching goes through `$flux.dark`, so the
    reactive store, the persistence and the class all move together.
    Nothing here ever force-writes a class the visitor has explicitly
    chosen against — the auth layout regression that AuthLayoutTest guards
    is a server-rendered `class="dark"`, which this script does not and
    cannot produce.

    With JavaScript disabled none of this runs: the page renders light, the
    same graceful fallback every other progressive enhancement in this
    codebase makes. docs/themes.md §3 records the full flow.
--}}
<script>
    (function () {
        var storageKey = 'flux.appearance';
        var stored = window.localStorage.getItem(storageKey);

        if (! stored) {
            stored = 'dark';
            window.localStorage.setItem(storageKey, stored);
        }

        var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        var shouldBeDark = stored === 'dark' || (stored === 'system' && prefersDark);

        document.documentElement.classList.toggle('dark', shouldBeDark);

        window.DevFolioTheme = {
            darkColor: '#0c0c0b',
            lightColor: '#f7f7f5',

            sync: function () {
                window.requestAnimationFrame(function () {
                    var meta = document.querySelector('meta[name="theme-color"]');

                    if (meta) {
                        meta.setAttribute(
                            'content',
                            document.documentElement.classList.contains('dark')
                                ? window.DevFolioTheme.darkColor
                                : window.DevFolioTheme.lightColor,
                        );
                    }
                });
            },

            transition: function () {
                document.documentElement.classList.add('theme-switching');

                window.setTimeout(function () {
                    document.documentElement.classList.remove('theme-switching');
                }, 260);
            },
        };

        if (window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (event) {
                if (window.localStorage.getItem(storageKey) === 'system') {
                    document.documentElement.classList.toggle('dark', event.matches);
                    window.DevFolioTheme.sync();
                }
            });
        }

        window.DevFolioTheme.sync();
    })();
</script>
