# Format images

The low-poly scenes on the home page's format cards (`public/images/formats/`), plus one for Battleship.
Each scene is a three.js module drawn once in headless Chromium and saved as
a 960×540 webp. Everything in them is modelled here; no game artwork is used.

```
node tools/formats/render.mjs            # all four
node tools/formats/render.mjs ge-drop    # one
```

The file name carries a hash of the image, so put the printed paths into
`formats` in `resources/js/Pages/Home.vue` and delete the old files.
