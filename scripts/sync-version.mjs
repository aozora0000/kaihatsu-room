#!/usr/bin/env node
import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const checkOnly = process.argv.includes('--check');
const unknownArgs = process.argv.slice(2).filter((arg) => arg !== '--check');
if (unknownArgs.length > 0) {
	console.error(`Unknown argument(s): ${unknownArgs.join(' ')}`);
	process.exit(1);
}

const packagePath = path.join(root, 'package.json');
const lockPath = path.join(root, 'package-lock.json');
const pluginPath = path.join(root, 'kaihatsu-room.php');

const packageJson = JSON.parse(fs.readFileSync(packagePath, 'utf8'));
const version = String(packageJson.version || '').trim();
const semver = /^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/;
if (!semver.test(version)) {
	console.error(`Invalid package.json version: "${version}"`);
	process.exit(1);
}

function replaceOnce(content, pattern, replacement, label) {
	const matches = content.match(new RegExp(pattern.source, pattern.flags.replace('g', '') + 'g'));
	const count = matches ? matches.length : 0;
	if (count !== 1) {
		throw new Error(`${label}: expected 1 match, found ${count}`);
	}
	return content.replace(pattern, replacement);
}

function syncLock(content) {
	let next = replaceOnce(
		content,
		/^  "version": "[^"]+",$/m,
		`  "version": "${version}",`,
		'package-lock.json root version'
	);
	next = replaceOnce(
		next,
		/(  "packages": \{\n    "": \{\n      "name": "[^"]+",\n      "version": ")[^"]+(")/,
		`$1${version}$2`,
		'package-lock.json packages[""].version'
	);
	return next;
}

function syncPlugin(content) {
	let next = replaceOnce(
		content,
		/^ \* Version: .*$/m,
		` * Version: ${version}`,
		'kaihatsu-room.php header Version'
	);
	next = replaceOnce(
		next,
		/define\( 'KAIHATSU_ROOM_VERSION', '[^']*' \);/,
		`define( 'KAIHATSU_ROOM_VERSION', '${version}' );`,
		'kaihatsu-room.php KAIHATSU_ROOM_VERSION'
	);
	return next;
}

const targets = [
	{ path: lockPath, label: 'package-lock.json', sync: syncLock },
	{ path: pluginPath, label: 'kaihatsu-room.php', sync: syncPlugin },
];

let failed = false;
for (const target of targets) {
	const current = fs.readFileSync(target.path, 'utf8');
	let expected;
	try {
		expected = target.sync(current);
	} catch (error) {
		console.error(error.message);
		process.exit(1);
	}
	if (current === expected) {
		console.log(`${target.label}: OK (${version})`);
		continue;
	}
	if (checkOnly) {
		console.error(`${target.label}: version is not ${version}`);
		failed = true;
		continue;
	}
	fs.writeFileSync(target.path, expected, 'utf8');
	console.log(`${target.label}: updated to ${version}`);
}

if (checkOnly && failed) {
	process.exit(1);
}
if (checkOnly) {
	console.log(`All versions match package.json (${version}).`);
} else {
	console.log(`Version synchronization complete (${version}).`);
}
