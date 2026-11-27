# Demo video

`promptcoach-demo.mp4` is a 3 minute 23 second walkthrough of the plugin: session list, setup form,
test cases, coaching iterations and saving the best prompt. It is recorded with Playwright
from an existing, completed coaching session. Nothing is submitted and no AI calls are made.

## Re-recording

Requires Node.js and ffmpeg.

1. Install Playwright: `npm install && npx playwright install chromium`
2. Save a logged-in admin session (a browser opens; log in, then close it):
   `npx playwright codegen --save-storage=auth.json http://yoursite/login/index.php`
3. Record: `DEMO_SITE=http://yoursite DEMO_SESSION=1 DEMO_COURSE=35 DEMO_CATEGORY=272 npm run demo`
4. For DaVinci Resolve, make a DNxHR copy. The free Linux version of Resolve cannot import H.264.
   `npm run resolve` writes `promptcoach-demo-resolve.mov` (DNxHR LB, about 480 MB, git-ignored).
5. German captions: `npm run demo:de` and `npm run resolve:de` write `promptcoach-demo_de.mp4` and
   `promptcoach-demo-resolve_de.mov`. The captions are in the `TEXT` table in `demo.js`. Moodle is shown in German (`?lang=de`, session only), so the German language pack must be installed.

`freeze.js` removes the blank white frames Chromium paints when it switches pages behind a title card (`npm run demo` runs it).

Each screen and caption stays up for its reading time (1.5 s plus 0.33 s a word), kept between 6 and 8 seconds.

`DEMO_SESSION` is a completed coaching session id. `DEMO_COURSE` and `DEMO_CATEGORY` pick the
question shown on the setup form.

`auth.json` holds a live session cookie. It is git-ignored; delete it when you are done.

`floss-edtech-logo-1024.png` is shown on the opening card. `logo.js` renders `../pix/logo.png` (512 px) from `../pix/icon.svg`:
`node logo.js ../pix/icon.svg ../pix/logo.png`
