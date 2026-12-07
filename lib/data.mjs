// Reads the site content from data/*.json (used by build.mjs and build-hosting.mjs)
import { readFileSync } from 'node:fs';

const read = (f) => JSON.parse(readFileSync(new URL(`../data/${f}.json`, import.meta.url), 'utf8'));
export const loadData = () => ({
  brands: read('brands'), models: read('models'), collections: read('collections'), posts: read('posts'), site: read('site'),
  translations: read('translations'),
});
