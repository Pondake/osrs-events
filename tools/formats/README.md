# Format images

The low-poly scenes on the home page's format cards and /about (`public/images/formats/`)
and the link previews of the site and the format guides (`public/images/og/`). Each scene is
a three.js module drawn once in headless Chromium. Everything in them is
modelled here; no game artwork is used.

```
node tools/formats/render.mjs              # every home card, 960×540 webp
node tools/formats/render.mjs ge-drop      # one
node tools/formats/render.mjs --og         # every link preview, 1200×630 jpg
node tools/formats/render.mjs --og bingo   # one
node tools/formats/render.mjs --art        # every picture for event cards, 320×320 webp
node tools/formats/render.mjs --art dragon # one
node tools/formats/render.mjs --supporters # the camp on /supporters
```

File names carry a hash of the image. For the home cards, put the printed
paths into `resources/js/Support/eventFormats.js` (`all` goes into
`resources/js/Pages/About.vue`) and delete the old files.
`--og` does both itself, through `resources/js/og-images.json`.

`--art` draws the pictures on event cards (`public/images/events/`): objects from
`art-items.js` on a transparent background, turned into a drawing by `filter.js`
(ink lines, wash). It writes `resources/js/event-art.json` itself. A new object also needs a
row in `ITEMS` in `resources/js/Support/eventArt.js` and words in
`resources/js/Support/eventArtWords.js`: `SURE` when they always mean the object,
`LOOSE` when a clan could be called that too.

`--supporters` draws the camp on /supporters (`public/images/supporters/`), through the same
ink filter: the clearing in three sizes, wide and tall, each at dusk and in two states of
firelight; the flames as a strip of frames; and every person and clan that can stand in it,
for each side of the fire, with and without firelight. The page fades between those to make
the fire flicker (`Components/SupportersCamp.vue`, `Support/campLight.js`). Everything is
in `supporters.js`. It writes `resources/js/supporters-camp.json` itself, with the places to
stand.

Without Playwright's own Chromium, point `CHROMIUM` at a binary.
