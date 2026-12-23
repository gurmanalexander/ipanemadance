/** Рисует титры и фон для сцен с телефоном тем же шрифтом, что и в приложении. */
const { chromium } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');

const work = process.argv[2];
const { segments, frames } = JSON.parse(fs.readFileSync(path.join(work, 'timeline.json'), 'utf8'));
const fonts = path.join(__dirname, '../node_modules/@fontsource-variable/onest/files');
const face = ['cyrillic', 'latin'].map((set) => {
    const data = fs.readFileSync(path.join(fonts, `onest-${set}-wght-normal.woff2`)).toString('base64');
    const range = set === 'cyrillic' ? 'U+0400-045F,U+2116' : 'U+0000-00FF,U+2000-206F';

    return `@font-face{font-family:Onest;font-weight:100 900;unicode-range:${range};src:url(data:font/woff2;base64,${data})}`;
}).join('');

(async () => {
    fs.mkdirSync(path.join(work, 'overlay'), { recursive: true });
    const browser = await chromium.launch();
    const page = await browser.newPage({ viewport: { width: 1920, height: 120 } });
    const style = `${face}*{box-sizing:border-box}body{margin:0;font-family:Onest;height:100vh}`;
    let chapter = '';

    for (const [index, segment] of segments.entries()) {
        chapter = segment.id === 'outro' ? '' : (segment.chapter ?? chapter);
        await page.setContent(`<style>${style}body{background:#16181d;color:#fff;display:grid;grid-template-columns:260px 1fr 260px;column-gap:48px;align-items:center;padding:0 40px}
            b{font-size:21px;font-weight:500;color:#7fd9b7;line-height:1.25}p{margin:0;font-size:30px;line-height:1.32;text-align:center;text-wrap:balance}</style><b>${chapter}</b><p>${segment.text}</p>`);
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: path.join(work, 'overlay', `caption-${String(index).padStart(2, '0')}.png`) });
    }

    await page.setViewportSize({ width: 1920, height: 960 });
    for (const [index, label] of [...new Set(frames.map((frame) => frame.phone).filter(Boolean))].entries()) {
        await page.setContent(`<style>${style}body{background:#dfe5e3;color:#16181d}p{position:absolute;left:150px;top:400px;margin:0;font-size:38px;font-weight:600;line-height:1.25}
            i{position:absolute;left:655px;top:-20px;width:610px;height:1000px;background:#16181d}</style><i></i><p>${label}</p>`);
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: path.join(work, 'overlay', `phone-${index}.png`) });
    }
    await browser.close();
})();
