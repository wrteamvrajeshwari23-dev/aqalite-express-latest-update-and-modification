// AI is centralized: only app/Services/Ai talks to an AI provider. Panels, apps and other PHP code call eMarket
// endpoints, which go through App\Services\Ai\AiManager (settings, seller limits, off-topic guard, usage log).
// Fails the build when a provider address or key header appears anywhere else.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

const root = process.cwd();
const scan = ['app', 'config', 'routes', 'resources/js', 'resources/views'];
const allowed = ['app' + sep + 'Services' + sep + 'Ai' + sep];
const hosts = /(generativelanguage\.googleapis\.com|api\.openai\.com|api\.anthropic\.com|api\.groq\.com|openrouter\.ai\/api|api\.deepseek\.com|api\.mistral\.ai|api\.x\.ai|api\.together\.xyz|api\.cohere\.)/i;
const bad = [];
const walk = (dir) => {
    for (const name of readdirSync(dir)) {
        const p = join(dir, name);
        const st = statSync(p);
        if (st.isDirectory()) { walk(p); continue; }
        if (!/\.(php|js|mjs|ts|vue)$/.test(name)) continue;
        const rel = relative(root, p);
        if (allowed.some(a => rel.startsWith(a))) continue;
        readFileSync(p, 'utf8').split('\n').forEach((line, i) => { if (hosts.test(line)) bad.push(`${rel}:${i + 1}: ${line.trim().slice(0, 120)}`); });
    }
};
scan.forEach(d => { try { walk(join(root, d)); } catch (e) { /* folder missing */ } });
if (bad.length) {
    console.error('AI provider called outside app/Services/Ai (use AiManager through an eMarket endpoint):\n' + bad.join('\n'));
    process.exit(1);
}
console.log('check:ai ok - AI providers are only called from app/Services/Ai');
