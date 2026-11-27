// Records a walkthrough of tool_promptcoach with title cards and captions.
// Read-only: no forms are submitted and no LLM calls are made.
// Setup: npm install; npx playwright codegen --save-storage=auth.json <site>/login/index.php (log in, close).
// Run: node demo.js, then ffmpeg (see README.md). Env: DEMO_SITE, DEMO_SESSION, DEMO_COURSE, DEMO_CATEGORY,
// DEMO_LANG (de for German captions, saved as promptcoach-demo_de.webm).
const { chromium } = require('playwright');
const fs = require('fs');

const SITE = process.env.DEMO_SITE || 'http://192.168.0.235/mdl52';
const TOOL = SITE + '/admin/tool/promptcoach/';
const SESSION = process.env.DEMO_SESSION || '1';
const COURSE = process.env.DEMO_COURSE || '35';
const CATEGORY = process.env.DEMO_CATEGORY || '272';
const LANG = process.env.DEMO_LANG || 'en';
const OUT = 'promptcoach-demo' + (LANG === 'en' ? '' : '_' + LANG) + '.webm';
const W = 1280, H = 720;
// Opening card logo, embedded so it does not depend on the web server.
const LOGO = 'data:image/png;base64,' + fs.readFileSync(__dirname + '/floss-edtech-logo-1024.png').toString('base64');

// Caption, card and page text in other languages, keyed by the English text.
const TEXT = {
  de: {
    'A Moodle admin tool that tunes AIText marking prompts so smaller, cheaper models grade like a frontier model':
      'Ein Moodle-Admin-Tool, das AIText-Bewertungsprompts so abstimmt, dass kleinere, günstigere Modelle wie ein Frontier-Modell bewerten',
    'Prompt Coach is in Site administration → Plugins → Admin tools':
      'Prompt Coach finden Sie unter Website-Administration → Plugins → Dienstprogramme',
    'Why?': 'Warum?',
    'Small models are cheap and can run locally, but they often mark AIText questions inconsistently. Prompt Coach uses a frontier "coach" model to rewrite the question\'s prompt until a small "target" model marks like the coach expects.':
      'Kleine Modelle sind günstig und laufen lokal, bewerten AIText-Fragen aber oft uneinheitlich. Prompt Coach lässt ein Frontier-Modell als „Coach“ den Prompt der Frage umschreiben, bis ein kleines „Zielmodell“ so bewertet, wie der Coach es erwartet.',
    '1. Coaching sessions': '1. Coaching-Sitzungen',
    'Each session tunes the prompt of one AIText question for one pair of models':
      'Jede Sitzung stimmt den Prompt einer AIText-Frage für ein Modellpaar ab',
    'Site administration → Prompt coach lists every coaching session':
      'Website-Administration → Prompt Coach listet alle Coaching-Sitzungen auf',
    'Each row shows the question, the coach model, the target model and the status':
      'Jede Zeile zeigt die Frage, das Coach-Modell, das Zielmodell und den Status',
    'Start a new session from here': 'Hier starten Sie eine neue Sitzung',
    '2. Set up a session': '2. Sitzung einrichten',
    'Pick a question, a coach model, a target model and the loop limits':
      'Wählen Sie eine Frage, ein Coach-Modell, ein Zielmodell und die Grenzen der Schleife',
    'First pick a course, then a question category': 'Zuerst einen Kurs, dann eine Fragenkategorie wählen',
    'Choose the AIText question whose prompt will be tuned':
      'Wählen Sie die AIText-Frage, deren Prompt abgestimmt werden soll',
    'Coach: the frontier model. It writes test cases, judges feedback and rewrites the prompt':
      'Coach: das Frontier-Modell. Es schreibt Testfälle, beurteilt Feedback und schreibt den Prompt um',
    'Target model: the smaller model being tuned. It marks each case exactly as AIText would':
      'Zielmodell: das kleinere Modell, das abgestimmt wird. Es bewertet jeden Fall genau wie AIText',
    'Feedback judge: optionally a third model, so the coach does not favour its own wording':
      'Feedback-Richter: optional ein drittes Modell, damit der Coach nicht seine eigenen Formulierungen bevorzugt',
    'Loop settings: maximum iterations, score target and patience (stop when no improvement)':
      'Schleife: maximale Iterationen, Zielwert und Geduld (Abbruch, wenn keine Verbesserung)',
    'Holdout: a share of cases hidden from the coach, to check the prompt is not just overfitted':
      'Holdout: ein Teil der Fälle bleibt dem Coach verborgen, um Überanpassung des Prompts zu erkennen',
    '3. Test cases': '3. Testfälle',
    'Your own anchor examples, the question\'s sample responses and coach-written responses, each with an expected mark and feedback':
      'Eigene Ankerbeispiele, die Beispielantworten der Frage und vom Coach geschriebene Antworten, jeweils mit erwarteter Bewertung und Feedback',
    'The session summary shows the models, the number of cases and an estimate of AI calls':
      'Die Übersicht zeigt die Modelle, die Anzahl der Fälle und eine Schätzung der KI-Aufrufe',
    'Each case has a student response, the mark and feedback expected, and a train or holdout split':
      'Jeder Fall hat eine Antwort, die erwartete Bewertung und das erwartete Feedback sowie die Zuordnung Training oder Holdout',
    'Review and edit cases before running. Add anchors such as a nonsense answer that must score zero':
      'Prüfen und bearbeiten Sie die Fälle vor dem Start. Fügen Sie Anker hinzu, etwa eine Unsinnsantwort, die null Punkte erhalten muss',
    '4. The coaching loop': '4. Die Coaching-Schleife',
    'The target model marks every case → the coach compares marks and feedback with what was expected → the coach rewrites the prompt → repeat':
      'Das Zielmodell bewertet jeden Fall → der Coach vergleicht Bewertung und Feedback mit den Erwartungen → der Coach schreibt den Prompt um → Wiederholung',
    'Each iteration scores the target model from 0 to 1 on training and holdout cases':
      'Jede Iteration bewertet das Zielmodell von 0 bis 1 auf Trainings- und Holdout-Fällen',
    'Iteration 0 is the original prompt. Here the score rose from 0.64 to 0.71':
      'Iteration 0 ist der ursprüngliche Prompt. Hier stieg der Wert von 0,64 auf 0,71',
    'The coach explains each rewrite, so you can see why the prompt changed':
      'Der Coach begründet jede Änderung, so sehen Sie, warum sich der Prompt geändert hat',
    'Below: the prompt changes side by side, then every case with the target model\'s mark and feedback':
      'Darunter: die Prompt-Änderungen nebeneinander, dann jeder Fall mit Bewertung und Feedback des Zielmodells',
    '5. Save the best prompt': '5. Den besten Prompt speichern',
    'The prompt with the best score (holdout score when there is a holdout) can be saved as a new version of the question':
      'Der Prompt mit dem besten Wert (bei Holdout der Holdout-Wert) kann als neue Version der Frage gespeichert werden',
    'Saves it as a new question version (when allowed in the plugin settings). Earlier versions are kept':
      'Speichert ihn als neue Fragenversion (wenn in den Plugin-Einstellungen erlaubt). Frühere Versionen bleiben erhalten',
    'tool_promptcoach · Moodle 5.x · requires qtype_aitext': 'tool_promptcoach · Moodle 5.x · benötigt qtype_aitext',
    // Moodle page text the highlights look for (lang/de/tool_promptcoach.php).
    'New coaching session': 'Neue Coaching-Sitzung',
    'Best': 'Beste',
    'Save as new question version': 'Als neue Fragenversion speichern',
  },
};
// The text in LANG, or the English text (with a warning) when there is no translation.
const t = (text) => {
  if (LANG === 'en' || ['Prompt Coach'].includes(text)) return text;
  if (!TEXT[LANG]?.[text]) console.warn(`No ${LANG} text for: ${text}`);
  return TEXT[LANG]?.[text] || text;
};

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
// Time to read text on screen: a fixed lead-in plus a comfortable per-word rate.
const readTime = (text) => 1500 + text.split(/\s+/).length * 330;
// How long each screen stays up: its reading time, kept between 6 and 8 seconds.
const hold = (text) => Math.min(8000, Math.max(6000, readTime(text)));
// The caption on screen, so a highlight lasts as long as its caption needs.
let lastCaption = '';

// Runs in every page. window.__demoCard(title, sub, logo) shows a full-screen title card, or
// changes the text of the one already showing so cards follow each other without the page
// flashing between them. A card stored in sessionStorage before a navigation is rebuilt as the
// next page loads, with the page hidden until then, so a new page never shows before its card.
function pageCardScript() {
  window.__demoCard = (t, s, l) => {
    let d = document.getElementById('demo-card');
    const fresh = !d;
    if (fresh) {
      d = document.createElement('div');
      d.id = 'demo-card';
      d.style.cssText = 'position:fixed;inset:0;z-index:99999;display:flex;flex-direction:column;' +
        'align-items:center;justify-content:center;background:#0f3d6e;color:#fff;font-family:system-ui,sans-serif;' +
        'text-align:center;padding:40px;opacity:0;transition:opacity .4s';
      document.body.appendChild(d);
    }
    d.innerHTML = (l ? `<img src="${l}" alt="" style="width:180px;height:180px;display:block;margin-bottom:30px">` : '') +
      `<div style="font-size:52px;font-weight:700;margin-bottom:18px">${t}</div>` +
      `<div style="font-size:26px;max-width:900px;line-height:1.4;opacity:.9">${s}</div>`;
    if (fresh) {
      requestAnimationFrame(() => (d.style.opacity = 1));
    }
  };
  const pending = sessionStorage.getItem('demo-card');
  if (pending) {
    sessionStorage.removeItem('demo-card');
    const cover = document.createElement('style');
    cover.textContent = 'html{background:#0f3d6e}body{visibility:hidden}';
    document.documentElement.appendChild(cover);
    document.addEventListener('DOMContentLoaded', () => {
      const { t, s } = JSON.parse(pending);
      window.__demoCard(t, s, '');
      const d = document.getElementById('demo-card');
      d.style.transition = 'none';
      d.style.opacity = 1;
      d.style.visibility = 'visible';
      cover.remove();
    });
  }
}

// Show a title card for ms. With keep, it stays up for the next card to replace.
async function card(page, title, sub, ms, logo = '', keep = false) {
  title = t(title);
  sub = t(sub);
  ms = ms ?? hold(title + ' ' + sub);
  await page.evaluate(([t, s, l]) => window.__demoCard(t, s, l), [title, sub, logo]);
  if (logo) {
    await page.waitForFunction(() => document.querySelector('#demo-card img')?.complete);
  }
  await wait(ms);
  if (keep) {
    return;
  }
  await page.evaluate(() => {
    const d = document.getElementById('demo-card');
    if (d) { d.style.opacity = 0; setTimeout(() => d.remove(), 400); }
  });
  await wait(500);
}

// Open a page behind a title card: the card goes up on the current page and is carried across.
async function openWithCard(page, url, title, sub) {
  await hideCaption(page);
  await page.evaluate(([t, s]) => {
    window.__demoCard(t, s, '');
    sessionStorage.setItem('demo-card', JSON.stringify({ t, s }));
  }, [t(title), t(sub)]);
  await wait(450);
  await page.goto(url);
  await card(page, title, sub);
}

async function caption(page, text) {
  text = t(text);
  lastCaption = text;
  await page.evaluate((t) => {
    let c = document.getElementById('demo-caption');
    if (!c) {
      c = document.createElement('div');
      c.id = 'demo-caption';
      c.style.cssText = 'position:fixed;left:50%;bottom:28px;transform:translateX(-50%);z-index:99998;' +
        'background:rgba(15,61,110,.94);color:#fff;font:600 22px system-ui,sans-serif;padding:12px 26px;' +
        'border-radius:10px;box-shadow:0 4px 18px rgba(0,0,0,.3);max-width:1100px;text-align:center';
      document.body.appendChild(c);
    }
    c.textContent = t;
  }, text);
}

// Show a caption and hold it long enough to read.
async function say(page, text) {
  await caption(page, text);
  await wait(hold(lastCaption));
}

async function hideCaption(page) {
  await page.evaluate(() => document.getElementById('demo-caption')?.remove());
}

async function highlight(page, locator, ms = hold(lastCaption)) {
  const el = locator.first();
  if (!(await el.count())) return;
  await el.scrollIntoViewIfNeeded();
  await el.evaluate((n) => {
    n.dataset.demoOutline = n.style.outline;
    n.style.outline = '4px solid #f5a623';
    n.style.outlineOffset = '4px';
  });
  await wait(ms);
  await el.evaluate((n) => { n.style.outline = n.dataset.demoOutline || ''; });
}

async function scrollThrough(page, ms = 8000) {
  const steps = 8;
  const total = await page.evaluate(() => document.body.scrollHeight - innerHeight);
  for (let i = 1; i <= steps; i++) {
    await page.evaluate((y) => window.scrollTo({ top: y, behavior: 'smooth' }), (total * i) / steps);
    await wait(ms / steps);
  }
}

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({
    storageState: 'auth.json',
    viewport: { width: W, height: H },
    recordVideo: { dir: 'video', size: { width: W, height: H } },
  });
  await context.addInitScript(pageCardScript);
  const page = await context.newPage();

  // Uses the saved login in auth.json. lang= sets the Moodle language for this session only.
  await page.goto(TOOL + 'index.php?lang=' + LANG);
  if (page.url().includes('/login/')) throw new Error('Saved login expired; log in again');
  await card(page, 'Prompt Coach', 'A Moodle admin tool that tunes AIText marking prompts so smaller, cheaper models grade like a frontier model', 8000, LOGO);
  // The session list behind the opening card gets its own screen, not just a glimpse.
  await say(page, 'Prompt Coach is in Site administration → Plugins → Admin tools');
  await hideCaption(page);
  const why = 'Small models are cheap and can run locally, but they often mark AIText questions inconsistently. ' +
    'Prompt Coach uses a frontier "coach" model to rewrite the question\'s prompt until a small "target" model marks like the coach expects.';
  await card(page, 'Why?', why, 8000, '', true);

  // 1. Session list.
  await card(page, '1. Coaching sessions', 'Each session tunes the prompt of one AIText question for one pair of models');
  await say(page, 'Site administration → Prompt coach lists every coaching session');
  await caption(page, 'Each row shows the question, the coach model, the target model and the status');
  await highlight(page, page.locator('table.generaltable'));
  await caption(page, 'Start a new session from here');
  await highlight(page, page.locator('button, input[type=submit]').filter({ hasText: t('New coaching session') }));
  await hideCaption(page);

  // 2. Setup form (not submitted).
  await openWithCard(page, TOOL + 'setup.php', '2. Set up a session', 'Pick a question, a coach model, a target model and the loop limits');
  await caption(page, 'First pick a course, then a question category');
  await highlight(page, page.locator('select').first());
  await page.goto(TOOL + `setup.php?courseid=${COURSE}&categoryid=${CATEGORY}`);
  await caption(page, 'Choose the AIText question whose prompt will be tuned');
  await highlight(page, page.locator('#id_questionid'));
  await page.evaluate(() => document.querySelectorAll('.collapsible-actions a.collapseexpand').forEach((a) => a.click()));
  await wait(600);
  await caption(page, 'Coach: the frontier model. It writes test cases, judges feedback and rewrites the prompt');
  await highlight(page, page.locator('#id_coachid'));
  await caption(page, 'Target model: the smaller model being tuned. It marks each case exactly as AIText would');
  await highlight(page, page.locator('#id_targetid'));
  await caption(page, 'Feedback judge: optionally a third model, so the coach does not favour its own wording');
  await highlight(page, page.locator('#id_judgeid'));
  await caption(page, 'Loop settings: maximum iterations, score target and patience (stop when no improvement)');
  await highlight(page, page.locator('#id_settingshdr'));
  await caption(page, 'Holdout: a share of cases hidden from the coach, to check the prompt is not just overfitted');
  await highlight(page, page.locator('#id_holdout'));
  await hideCaption(page);

  // 3. Test cases.
  await openWithCard(page, TOOL + 'cases.php?id=' + SESSION, '3. Test cases', 'Your own anchor examples, the question\'s sample responses and coach-written responses, each with an expected mark and feedback');
  await say(page, 'The session summary shows the models, the number of cases and an estimate of AI calls');
  await caption(page, 'Each case has a student response, the mark and feedback expected, and a train or holdout split');
  await highlight(page, page.locator('table.generaltable'));
  await say(page, 'Review and edit cases before running. Add anchors such as a nonsense answer that must score zero');
  await scrollThrough(page);
  await hideCaption(page);

  // 4. Results and iterations.
  await openWithCard(page, TOOL + 'view.php?id=' + SESSION, '4. The coaching loop', 'The target model marks every case → the coach compares marks and feedback with what was expected → the coach rewrites the prompt → repeat');
  await caption(page, 'Each iteration scores the target model from 0 to 1 on training and holdout cases');
  await highlight(page, page.locator('table.generaltable').first());
  await caption(page, 'Iteration 0 is the original prompt. Here the score rose from 0.64 to 0.71');
  await highlight(page, page.locator('table.generaltable tr', { hasText: t('Best') }));
  await say(page, 'The coach explains each rewrite, so you can see why the prompt changed');
  await say(page, 'Below: the prompt changes side by side, then every case with the target model\'s mark and feedback');
  await scrollThrough(page);
  await hideCaption(page);

  // 5. Apply.
  await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'smooth' }));
  await wait(1000);
  await card(page, '5. Save the best prompt', 'The prompt with the best score (holdout score when there is a holdout) can be saved as a new version of the question');
  await caption(page, 'Saves it as a new question version (when allowed in the plugin settings). Earlier versions are kept');
  await highlight(page, page.locator('button, input[type=submit]').filter({ hasText: t('Save as new question version') }));
  await hideCaption(page);

  await card(page, 'Prompt Coach', 'tool_promptcoach · Moodle 5.x · requires qtype_aitext', undefined, '', true);

  const video = page.video();
  await context.close();
  await browser.close();
  const src = await video.path();
  fs.renameSync(src, OUT);

  console.log('Saved ' + OUT);
})().catch((e) => { console.error(e.message); process.exit(1); });
