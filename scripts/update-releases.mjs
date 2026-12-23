#!/usr/bin/env node
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
const options = {};

for (let i = 0; i < args.length; i += 1) {
	const arg = args[i];
	if (!arg.startsWith('--')) {
		console.error(`Unknown argument: ${arg}`);
		process.exit(1);
	}
	const key = arg.slice(2);
	if (key === 'prerelease') {
		options.prerelease = true;
		continue;
	}
	if (key === 'check') {
		options.check = true;
		continue;
	}
	if (i + 1 >= args.length) {
		console.error(`Missing value for --${key}`);
		process.exit(1);
	}
	options[key] = args[++i];
}

const packageJson = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'));
const pluginFile = fs.readFileSync(path.join(root, 'kaihatsu-room.php'), 'utf8');
const manifestPath = path.join(root, 'releases.json');
const repo = process.env.GITHUB_REPOSITORY || 'aozora0000/kaihatsu-room';
const version = String(options.version || packageJson.version || '').trim();
const semver = /^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/;

if (!semver.test(version)) {
	console.error(`Invalid release version: "${version}"`);
	process.exit(1);
}
const tag = String(options.tag || `v${version}`).trim();
if (!/^v[0-9A-Za-z._-]+$/.test(tag)) {
	console.error(`Invalid tag: "${tag}"`);
	process.exit(1);
}

const pluginVersion = pluginFile.match(/^ \* Version:\s*([^\s]+)\s*$/m);
if (!pluginVersion || pluginVersion[1] !== version) {
	console.error(`kaihatsu-room.php version does not match release version ${version}`);
	process.exit(1);
}

const requiresPhp = (pluginFile.match(/^ \* Requires PHP:\s*([^\s]+)\s*$/m) || [])[1] || '7.4';
const requiresWp = (pluginFile.match(/^ \* Requires at least:\s*([^\s]+)\s*$/m) || [])[1] || '6.0';
const testedWp = String(options['tested-wp'] || process.env.TESTED_WP || '7.2').trim();
const publishedAt = String(options['published-at'] || new Date().toISOString().replace(/\.\d{3}Z$/, 'Z')).trim();
const zipPath = path.join(root, String(options.zip || 'kaihatsu-room.zip'));
let sha256 = String(options.sha256 || process.env.RELEASE_SHA256 || '').trim().toLowerCase();
if (!/^[a-f0-9]{64}$/.test(sha256)) {
	if (!fs.existsSync(zipPath)) {
		console.error('Kaihatsu ZIP not found; pass --sha256 or build kaihatsu-room.zip first.');
		process.exit(1);
	}
	sha256 = crypto.createHash('sha256').update(fs.readFileSync(zipPath)).digest('hex');
}

const packageUrl = `https://github.com/${repo}/releases/download/${tag}/kaihatsu-room.zip`;
const changelogUrl = `https://github.com/${repo}/releases/tag/${tag}`;
const prerelease = Boolean(options.prerelease) || version.includes('-');

const defaultManifest = { schema_version: 1, slug: 'kaihatsu-room', releases: [] };
let manifest = defaultManifest;
if (fs.existsSync(manifestPath)) {
	try {
		manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
	} catch (error) {
		console.error(`Failed to parse releases.json: ${error.message}`);
		process.exit(1);
	}
	if (!manifest || manifest.schema_version !== 1 || manifest.slug !== 'kaihatsu-room' || !Array.isArray(manifest.releases)) {
		console.error('releases.json schema is invalid; refusing to overwrite history.');
		process.exit(1);
	}
}

const release = {
	version,
	requires_php: requiresPhp,
	requires_wp: requiresWp,
	tested_wp: testedWp,
	prerelease,
	published_at: publishedAt,
	package: packageUrl,
	sha256,
	changelog_url: changelogUrl,
};
for (const key of ['max-php', 'max-wp']) {
	if (options[key]) {
		release[key.replace('-', '_')] = String(options[key]);
	}
}

const existingIndex = manifest.releases.findIndex((item) => item && item.version === version);
if (existingIndex >= 0) {
	manifest.releases[existingIndex] = release;
} else {
	manifest.releases.push(release);
}

function compareSemver(a, b) {
	const parse = (value) => {
		const [core, suffix = ''] = String(value).split(/-(.+)/, 2);
		return { parts: core.split('.').map(Number), suffix };
	};
	const av = parse(a.version);
	const bv = parse(b.version);
	for (let i = 0; i < 3; i += 1) {
		const diff = (av.parts[i] || 0) - (bv.parts[i] || 0);
		if (diff !== 0) {
			return diff;
		}
	}
	if (av.suffix === bv.suffix) {
		return 0;
	}
	if (!av.suffix) {
		return 1;
	}
	if (!bv.suffix) {
		return -1;
	}
	return av.suffix.localeCompare(bv.suffix);
}

manifest.releases.sort((a, b) => compareSemver(b, a));
const seen = new Set();
for (const item of manifest.releases) {
	if (!item || !semver.test(String(item.version || '')) || seen.has(item.version)) {
		console.error('releases.json contains an invalid or duplicate version.');
		process.exit(1);
	}
	seen.add(item.version);
	if (!/^https:\/\/github\.com\/[^/]+\/[^/]+\/releases\/download\/[^/]+\/kaihatsu-room\.zip$/.test(String(item.package || ''))) {
		console.error(`Invalid package URL for ${item.version}.`);
		process.exit(1);
	}
	if (!/^[a-f0-9]{64}$/i.test(String(item.sha256 || ''))) {
		console.error(`Invalid sha256 for ${item.version}.`);
		process.exit(1);
	}
}

const output = `${JSON.stringify(manifest, null, 2)}\n`;
if (options.check) {
	if (!fs.existsSync(manifestPath) || fs.readFileSync(manifestPath, 'utf8') !== output) {
		console.error('releases.json is not up to date.');
		process.exit(1);
	}
	console.log(`releases.json is up to date (${version}).`);
	process.exit(0);
}
const tmp = `${manifestPath}.tmp`;
fs.writeFileSync(tmp, output, 'utf8');
fs.renameSync(tmp, manifestPath);
console.log(`releases.json updated with ${version} (${tag}).`);
