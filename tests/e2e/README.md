# End-to-end tests

`run.sh` starts a small stand-in for WordPress (`fakewp.php`) that runs the
real theme and the greenbroom-core plugin, seeds it (`seed.php`), then
`run.js` clicks through the cleaner and Manager OS journeys in a real
browser and checks nothing scrolls sideways on a phone.

    bash tests/e2e/run.sh

Needs PHP 8 and Node with Playwright (`npm install --no-save playwright`
then `npx playwright install chromium`). Set `GB_E2E_SHOTS=/some/folder`
to keep phone screenshots. It is a test tool only; nothing here is deployed.

GitHub runs it on every pull request (`.github/workflows/tests.yml`).
