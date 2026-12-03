// Bygger admin-appen: TypeScript → én ES-modul-fil, CSS samles. Kør: npm run build
import { build, context } from 'esbuild';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';

const out = new URL('../plugin/fotoindeks/assets/admin/', import.meta.url);
mkdirSync(out, { recursive: true });
const css = readFileSync(new URL('./src/base.css', import.meta.url), 'utf8') + '\n' + readFileSync(new URL('./src/app.css', import.meta.url), 'utf8');
writeFileSync(new URL('app.css', out), css);

const options = { entryPoints: [new URL('./src/main.ts', import.meta.url).pathname], bundle: true, format: 'esm', target: 'es2022', minify: !process.argv.includes("--dev"), sourcemap: false, outfile: new URL('main.js', out).pathname, legalComments: 'none' };
if (process.argv.includes('--watch')) {
  const ctx = await context(options);
  await ctx.watch();
  console.log('Holder øje med ændringer …');
} else {
  await build(options);
  console.log('Admin-app bygget.');
}
