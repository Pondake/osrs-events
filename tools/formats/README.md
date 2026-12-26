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
```

File names carry a hash of the image. For the home cards, put the printed
paths into `resources/js/Support/eventFormats.js` (`all` goes into
`resources/js/Pages/About.vue`) and delete the old files.
`--og` does both itself, through `resources/js/og-images.json`.

Without Playwright's own Chromium, point `CHROMIUM` at a binary.
