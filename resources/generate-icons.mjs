import { readFile, writeFile } from 'node:fs/promises';
import { chromium } from '@playwright/test';

const asset = (name) => new URL('../public/' + name, import.meta.url);
const master = await readFile(asset('icon.svg'), 'utf8');
const maskable = master
    .replace(' rx="12"', '')
    .replace('<path', '<g transform="translate(6.4 6.4) scale(.8)">\n    <path')
    .replaceAll('    <path', '        <path')
    .replace('</svg>', '    </g>\n</svg>');
const print = master
    .replace(/<rect[^>]+>/, '')
    .replaceAll(/fill="#\w+"/g, 'fill="black"');

await writeFile(asset('favicon.svg'), master);
await writeFile(asset('maskable-icon.svg'), maskable);

const browser = await chromium.launch();

try {
    const page = await browser.newPage();
    const render = async (svg, size) => {
        const data = await page.evaluate(
            async ({ svg, size }) => {
                const image = new Image(size, size);
                image.src =
                    'data:image/svg+xml;charset=utf-8,' +
                    encodeURIComponent(svg);
                await image.decode();
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = size;
                canvas.getContext('2d').drawImage(image, 0, 0, size, size);

                return canvas.toDataURL().split(',')[1];
            },
            { svg, size },
        );

        return Buffer.from(data, 'base64');
    };

    for (const [prefix, sizes] of Object.entries({
        'Icons/prism-icon': [192, 512],
        'android-icon': [36, 48, 72, 96, 144, 192],
        'apple-icon': [57, 60, 72, 76, 114, 120, 144, 152, 180],
        'ms-icon': [70, 144, 150, 310],
        favicon: [16, 32, 96],
    })) {
        for (const size of sizes) {
            const svg = prefix === 'favicon' ? master : maskable;
            await writeFile(
                asset(`${prefix}-${size}x${size}.png`),
                await render(svg, size),
            );
        }
    }

    await writeFile(asset('apple-touch-icon.png'), await render(maskable, 180));
    await writeFile(asset('Icons/prism-print.png'), await render(print, 256));

    // ICO directory entries point to independent PNG frames.
    const sizes = [16, 32, 48, 64, 128, 256];
    const header = Buffer.alloc(6 + 16 * sizes.length);
    header.writeUInt16LE(1, 2);
    header.writeUInt16LE(sizes.length, 4);
    const frames = [];
    let offset = header.length;

    for (const [index, size] of sizes.entries()) {
        const frame = await render(master, size);
        const entry = 6 + index * 16;
        header[entry] = header[entry + 1] = size % 256;
        header.writeUInt16LE(1, entry + 4);
        header.writeUInt16LE(32, entry + 6);
        header.writeUInt32LE(frame.length, entry + 8);
        header.writeUInt32LE(offset, entry + 12);
        offset += frame.length;
        frames.push(frame);
    }

    await writeFile(asset('favicon.ico'), Buffer.concat([header, ...frames]));
} finally {
    await browser.close();
}
