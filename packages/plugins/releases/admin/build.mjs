// Builds admin/src into admin/dist/index.mjs, the file strapi-php projects bundle with the admin.
// `--check` fails when the committed file is not what the sources build to.
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'esbuild';

const adminDir = path.dirname(fileURLToPath(import.meta.url));
const outfile = path.join(adminDir, 'dist', 'index.mjs');

// Provided by the project's admin build: one copy of each, shared with the rest of the admin.
const external = [
  'react',
  'react/jsx-runtime',
  'react-dom',
  'react-intl',
  'react-router-dom',
  'styled-components',
  '@strapi/admin',
  '@strapi/admin/*',
  '@strapi/strapi',
  '@strapi/strapi/*',
  '@strapi/design-system',
  '@strapi/icons',
];

const result = await build({
  entryPoints: [path.join(adminDir, 'src', 'index.jsx')],
  bundle: true,
  format: 'esm',
  platform: 'browser',
  target: 'es2020',
  jsx: 'automatic',
  external,
  legalComments: 'none',
  charset: 'utf8',
  write: false,
  outfile,
});

const banner = '// Built from admin/src by `npm run build` in packages/plugins/releases. Do not edit.\n';
const code = banner + result.outputFiles[0].text;

if (process.argv.includes('--check')) {
  const committed = await readFile(outfile, 'utf8').catch(() => '');
  if (committed !== code) {
    console.error('admin/dist/index.mjs is out of date: run `npm run build` in packages/plugins/releases');
    process.exit(1);
  }
  console.log('admin/dist/index.mjs is up to date');
} else {
  await mkdir(path.dirname(outfile), { recursive: true });
  await writeFile(outfile, code);
  console.log(`wrote ${path.relative(process.cwd(), outfile)}`);
}
