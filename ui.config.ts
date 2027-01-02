export const uiConfig = {
    colors: {
        primary: 'amber',
        neutral: 'stone',
        // A quieter red than Tailwind's, defined in app.css.
        error: 'brick',
    },
    button: {
        slots: {
            // 44px minimum on phones, whatever size the button asks for.
            //
            // Measured on a real event page at 375px: the action row
            // ("Participants", "Leave event", "Event settings") renders at
            // `size="sm"` = 28px tall, and the header's icon buttons at 32px.
            // Apple's floor is 44 and Android's is 48; six 28px targets
            // wrapping over two lines is a mikado game with a thumb.
            //
            // Here rather than on each call site, because the sizes are
            // right on a desktop — this is about the input device, not about
            // the emphasis of any one button. min-w matters for the
            // icon-only ones, which would otherwise grow tall and stay
            // narrow; on a button with a label it is inert.
            base: ['cursor-pointer', 'select-none', 'max-sm:min-h-11', 'max-sm:min-w-11'],
        },
        // Nuxt UI does not centre the content, so an icon-only button grown
        // to 44px above kept its icon in the left corner.
        variants: {
            // A string, not `{ base }`: Nuxt UI declares this variant as a
            // string and an object here ends up as "[object Object]".
            square: {
                true: 'justify-center',
            },
        },
        // Nuxt UI's solid variant is `text-inverted bg-{color}`, and
        // `--ui-text-inverted` is white in light mode. On amber that's white
        // on #fe9a00 = 2.15:1 — below even the 3:1 large-text floor. Dark mode
        // already resolves text-inverted to dark ink and scores 10.17:1, so
        // only light mode was broken. Pinning the brand ink for both modes
        // gives 8.14:1 light / 10.17:1 dark and keeps the gold fill vivid,
        // which darkening the background to amber-700 would have cost.
        // Scoped to primary on purpose: error/success are dark enough that
        // white text is correct there.
        compoundVariants: [
            {
                color: 'primary',
                variant: 'solid',
                class: 'text-[#1c1919]',
            },
        ],
    },
    header: { slots: { root: 'not-dark:bg-(--site-header)/90 not-dark:border-(--site-header-border)' } },
    // Same 44px floor for form triggers on phones. Their menus sit above the
    // z-[60] modal, like the popover below.
    input: { slots: { base: 'max-sm:min-h-11' } },
    formField: { slots: { description: 'text-muted mb-2' } },
    // Nuxt UI's sm:p-6 took a fifth of the ~256px sidebar columns. The sm:
    // classes are repeated because tailwind-merge keeps the default's otherwise.
    card: {
        slots: {
            header: 'px-4 py-3 sm:px-4',
            body: 'p-4 sm:p-4',
            footer: 'px-4 py-3 sm:px-4',
        },
    },
    select: { slots: { base: 'max-sm:min-h-11', content: 'z-[70]' } },
    selectMenu: { slots: { base: 'max-sm:min-h-11', content: 'z-[70]' } },
    inputMenu: { slots: { base: 'max-sm:min-h-11', trailing: 'max-sm:min-w-11 justify-center', content: 'z-[70]' } },
    dropdownMenu: { slots: { content: 'z-[70]' } },
    contextMenu: { slots: { content: 'z-[70]' } },
    breadcrumb: {
        slots: {
            link: 'max-sm:min-h-11',
        },
    },
    // A modal is portalled to <body> with z-index:auto, and the header is a
    // sticky z-50 stacking context — so on a short viewport the header
    // painted over the top of the dialog and cut its title in half. The same
    // bug AppHeader's hover popover already carries a z-[60] for; fixed here
    // once instead of per modal, because every dialog in the app is under
    // that header. The overlay is lifted with it, or it would dim the page
    // and leave the header bright above its own dialog.
    // `wrapper` keeps a description that wraps clear of the close button,
    // which is absolutely positioned in the header's corner.
    // On a phone the dialog takes almost the full width and gets a roomier
    // header. Header and footer must not shrink: a tall body squeezed them
    // and cut the title off at the top. With the close button grown to 44px
    // there (see `button`), the default top-4 lines it up with the title.
    modal: {
        slots: {
            overlay: 'z-[60]',
            content: 'z-[60] max-sm:max-h-[calc(100dvh-1rem)]',
            header: 'shrink-0 max-sm:py-5',
            footer: 'shrink-0',
            wrapper: 'pe-10 max-sm:pe-12',
            close: 'max-sm:end-1.5',
        },
        variants: {
            fullscreen: {
                false: { content: 'max-sm:w-[calc(100vw-1rem)]' },
            },
        },
    },
    // Above the z-[60] modal, or a popover opened from inside a dialog sits
    // under its overlay and cannot be clicked.
    popover: {
        slots: {
            content: 'z-[70]',
        },
    },
    // A sentence wraps at a readable width instead of running across the
    // page on one truncated line.
    tooltip: {
        slots: {
            content: 'z-[70] h-auto max-w-64 py-1.5',
            text: 'whitespace-normal leading-snug',
        },
    },
    // Same stacking context, same fix: a slideover and a drawer are the same
    // kind of portalled panel.
    slideover: {
        slots: {
            overlay: 'z-[60]',
            content: 'z-[60]',
        },
    },
    drawer: {
        slots: {
            overlay: 'z-[60]',
            content: 'z-[60]',
        },
    },
    // A 20px switch, with a hit area that reaches 44px on a phone.
    switch: {
        slots: {
            base: 'relative max-sm:before:absolute max-sm:before:-inset-x-2 max-sm:before:-inset-y-3',
        },
    },
    // A centred button row on a phone starts every line somewhere else and
    // leaves ragged gaps. Start left and let each button grow, so the row
    // fills the column edge to edge.
    pageHero: { slots: { links: 'max-sm:justify-start max-sm:*:grow max-sm:*:justify-center' } },
    pageSection: { slots: { links: 'max-sm:justify-start max-sm:*:grow max-sm:*:justify-center' } },
    pageCta: { slots: { links: 'max-sm:justify-start max-sm:*:grow max-sm:*:justify-center' } },
    main: {
        base: 'min-h-[calc(100vh-var(--ui-header-height)-var(--ui-footer-height,0px))]',
    },
};
