import 'altcha/external';
import 'altcha/i18n/de';
import 'altcha/altcha.css';
import worker from 'altcha/workers/pbkdf2?raw';

const url = URL.createObjectURL(new Blob([worker], { type: 'text/javascript' }));

globalThis.$altcha.algorithms.set('PBKDF2/SHA-256', () => new Worker(url));
