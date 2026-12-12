// Copies the front-end libraries from node_modules to public/ (and the Lucide
// icons the screens use to resources/svg/lucide), so production serves them as
// static files: no CDN and no Node. Run with `npm run vendor` after updating a
// version in package.json, and commit the copied files.
import { copyFileSync, mkdirSync, existsSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';

const nm = (...p) => join('node_modules', ...p);
const copy = (from, to) => {
    if (!existsSync(from)) throw new Error(`Arquivo não encontrado: ${from}`);
    mkdirSync(dirname(to), { recursive: true });
    copyFileSync(from, to);
};

// Chart.js (MIT)
copy(nm('chart.js', 'dist', 'chart.umd.js'), 'public/vendor/chartjs/chart.umd.js');
copy(nm('chart.js', 'LICENSE.md'), 'public/vendor/chartjs/LICENSE.md');

// Driver.js (MIT)
copy(nm('driver.js', 'dist', 'driver.js.iife.js'), 'public/vendor/driverjs/driver.js.iife.js');
copy(nm('driver.js', 'dist', 'driver.css'), 'public/vendor/driverjs/driver.css');
copy(nm('driver.js', 'license'), 'public/vendor/driverjs/LICENSE');

// Fonts (SIL Open Font License 1.1): Inter for text, Sora for headings.
for (const [pkg, family] of [['inter', 'inter'], ['sora', 'sora']]) {
    for (const subset of ['latin', 'latin-ext']) {
        copy(nm('@fontsource-variable', pkg, 'files', `${family}-${subset}-wght-normal.woff2`), `public/fonts/${family}-${subset}-wght-normal.woff2`);
    }
    copy(nm('@fontsource-variable', pkg, 'LICENSE'), `public/fonts/LICENSE-${family}.txt`);
}

// Lucide icons (ISC): only the ones the screens use, inlined by <x-icon>.
export const ICONS = [
    'layout-dashboard', 'file-text', 'files', 'upload', 'settings', 'circle-help', 'log-out', 'chevron-left',
    'chevron-right', 'chevron-down', 'menu', 'x', 'triangle-alert', 'circle-check', 'clock', 'trending-down',
    'trending-up', 'circle-minus', 'file-down', 'refresh-cw', 'sparkles', 'calendar-clock', 'building-2',
    'landmark', 'scale', 'users', 'search', 'eye', 'check', 'list-checks', 'book-open', 'shield-check', 'info',
    'arrow-right', 'play', 'file-search', 'inbox', 'chart-pie', 'chart-column', 'banknote', 'piggy-bank',
    'hourglass', 'file-check', 'lock', 'mail', 'zoom-in', 'zoom-out', 'history', 'rotate-ccw', 'circle-dashed',
    'hard-hat', 'database', 'square-check', 'square', 'graduation-cap', 'file-warning', 'loader-circle',
    'user-plus', 'user-cog', 'user-x', 'user-check', 'key-round', 'send', 'gauge', 'bot', 'calendar-x', 'briefcase-business',
    'file-pen', 'hand-coins', 'shield-alert', 'clipboard-check', 'alarm-clock', 'file-type', 'circle-x',
];
rmSync('resources/svg/lucide', { recursive: true, force: true });
for (const icon of ICONS) {
    copy(nm('lucide-static', 'icons', `${icon}.svg`), `resources/svg/lucide/${icon}.svg`);
}
copy(nm('lucide-static', 'LICENSE'), 'resources/svg/lucide/LICENSE');

console.log(`Copiados: Chart.js, Driver.js, Inter, Sora e ${ICONS.length} ícones Lucide.`);
