// Writes freeze.txt (freeze_de.txt for promptcoach-demo_de.webm), an ffmpeg -filter_complex graph (output [out]) that cleans the recording.
// Chromium paints a blank white frame while it switches pages, even behind a title card, and
// the recording starts on a blank page. This finds those frames by brightness (title cards are
// dark navy, Moodle pages are light): the white frames before the first card are trimmed, and
// any white flash under half a second between two cards is replaced by the card frame before it.
// Run: node freeze.js promptcoach-demo.webm
const { execFileSync } = require('child_process');
const fs = require('fs');

const FPS = 30, W = 32, H = 18;
const raw = execFileSync('ffmpeg', ['-loglevel', 'error', '-i', process.argv[2],
  '-vf', `fps=${FPS},scale=${W}:${H},format=gray`, '-f', 'rawvideo', '-'], { maxBuffer: 1 << 30 });
const dark = [];
for (let i = 0; i < raw.length; i += W * H) {
  let sum = 0;
  for (let j = i; j < i + W * H; j++) {
    sum += raw[j];
  }
  dark.push(sum / (W * H) < 110);
}

// Runs of card (dark) and page (light) frames.
const runs = [];
dark.forEach((d, i) => {
  const last = runs[runs.length - 1];
  if (last && last.dark === d) {
    last.end = i;
  } else {
    runs.push({ dark: d, start: i, end: i });
  }
});

const trim = runs[0] && !runs[0].dark ? runs[0].end + 1 : 0;
const flashes = runs.filter((r, i) => !r.dark && i > 0 && i < runs.length - 1 &&
  r.end - r.start + 1 < FPS / 2 && runs[i - 1].dark && runs[i + 1].dark);

const n = flashes.length;
let graph = `[0:v]fps=${FPS},trim=start_frame=${trim},setpts=PTS-STARTPTS`;
graph += n ? `,split=${n + 1}[v0]` + flashes.map((_, i) => `[r${i}]`).join('') : '[out]';
flashes.forEach((f, i) => {
  const first = f.start - trim;
  graph += `;[v${i}][r${i}]freezeframes=first=${first}:last=${f.end - trim + 1}:replace=${first - 1}` +
    (i === n - 1 ? '[out]' : `[v${i + 1}]`);
});
fs.writeFileSync('freeze' + (process.argv[2].match(/(_\w+)\.webm$/)?.[1] || '') + '.txt', graph);
console.log(`Trimmed ${trim} blank frames; held the card over ${n} page switch(es).`);
