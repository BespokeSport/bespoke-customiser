// Checks "BEspoke Order.jsx" (or the script named) against the old JavaScript (ES3) that Photoshop's
// ExtendScript runs. Node accepts newer JavaScript, so a plain syntax check
// missed `var final` (a reserved word in ES3), which stopped the script in
// Photoshop on 4 Nov 2026. Run before every copy to the NAS:
//
//   node tools/photoshop/check-es3.mjs
//   node tools/photoshop/check-es3.mjs "tools/illustrator/BEspoke Boot Stickers.jsx"
//
// Needs the `acorn` package (npm i acorn) somewhere Node can find it.
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
let acorn;
try {
  acorn = require('acorn');
} catch {
  console.error('Install acorn first: npm i acorn');
  process.exit(2);
}

const file = process.argv[2] || fileURLToPath(new URL('BEspoke Order.jsx', import.meta.url));
// "#target photoshop" (or illustrator) is ExtendScript's own line, not JavaScript.
const src = readFileSync(file, 'utf8').replace(/^#target.*$/m, '');

let failed = false;
try {
  acorn.parse(src, { ecmaVersion: 3, allowReserved: false });
} catch (e) {
  console.error('Not valid ES3: ' + e.message);
  failed = true;
}

// ES3 has no `let`, `const`, arrow functions or template strings either;
// acorn's ES3 mode rejects those above. These are newer methods ExtendScript
// lacks, which parse fine but fail when run.
const missing = ['.forEach(', '.map(', '.filter(', '.indexOf(', '.trim()', 'JSON.', 'Object.keys('];
src.split('\n').forEach((line, i) => {
  for (const m of missing) {
    // indexOf on strings is fine in ES3; only flag it on arrays we can't tell
    // apart, so skip it here and rely on review.
    if (m === '.indexOf(') continue;
    if (line.includes(m)) {
      console.error(`Line ${i + 1}: uses ${m} which ExtendScript does not have`);
      failed = true;
    }
  }
});

console.log(failed ? 'FAILED - do not copy to the NAS' : 'OK for ExtendScript (ES3)');
process.exit(failed ? 1 : 0);
