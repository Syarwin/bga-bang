// tsconfig.json skips library checks only for bga-framework.d.ts, synced from BGA with errors of its own.
// This checks our declaration files too and drops that one file's diagnostics.
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import ts from 'typescript';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const configPath = path.join(root, 'tsconfig.json');
const ignoredFile = path.join(root, 'bga-framework.d.ts');

const host = {
    getCanonicalFileName: (fileName) => fileName,
    getCurrentDirectory: () => root,
    getNewLine: () => '\n',
};

const { config, error } = ts.readConfigFile(configPath, ts.sys.readFile);
if (error) {
    process.stderr.write(ts.formatDiagnosticsWithColorAndContext([error], host));
    process.exit(1);
}

const parsed = ts.parseJsonConfigFileContent(config, ts.sys, root, { skipLibCheck: false, noEmit: true }, configPath);
const program = ts.createProgram(parsed.fileNames, parsed.options);

const diagnostics = [...parsed.errors, ...ts.getPreEmitDiagnostics(program)]
    .filter((d) => d.file === undefined || path.resolve(d.file.fileName) !== ignoredFile);

if (diagnostics.length > 0) {
    process.stderr.write(ts.formatDiagnosticsWithColorAndContext(diagnostics, host));
    process.stderr.write(`\n${diagnostics.length} error(s), not counting bga-framework.d.ts.\n`);
    process.exit(1);
}

console.log(`typecheck: ${parsed.fileNames.length} files, no errors (bga-framework.d.ts not checked).`);
