Run from project root with Node.js:

```sh
npm install --prefix /tmp/ensha-dom-deps --no-save --package-lock=false jsdom
NODE_PATH=/tmp/ensha-dom-deps/node_modules node tests/dom/v033-smoke.cjs
```

This is a DOM behavior smoke test; it does not validate browser layout or a live WordPress/Laravel integration.
