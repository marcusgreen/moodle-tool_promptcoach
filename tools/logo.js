const { chromium } = require('playwright');
const fs = require('fs');
(async () => {
  // Recentre the icon artwork (spans x 3-23, y 2-19) in a square viewBox.
  const svg = fs.readFileSync(process.argv[2], 'utf8')
    .replace(/width="\d+" height="\d+" viewBox="[^"]+"/, 'width="370" height="370" viewBox="2 -0.5 22 22"');
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 512, height: 512 } });
  await p.setContent(`<body style="margin:0;background:transparent">
    <div style="width:512px;height:512px;border-radius:96px;background:#fff;display:flex;align-items:center;justify-content:center">${svg}</div></body>`);
  await p.screenshot({ path: process.argv[3], omitBackground: true });
  await b.close();
})();
