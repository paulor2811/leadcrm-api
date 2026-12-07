// Teste de carga da API (k6). Como rodar e resultados: docs/testes-de-carga.md
import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const BASE = __ENV.BASE_URL || 'http://app-load/api/leads';
const VUS = Number(__ENV.VUS || 50);
const serverErrors = new Counter('server_errors');

export const options = {
    stages: [
        { duration: '20s', target: VUS },
        { duration: '60s', target: VUS },
        { duration: '10s', target: 0 },
    ],
    thresholds: {
        server_errors: ['count==0'],
        checks: ['rate>0.99'],
        'http_req_duration{kind:read}': ['p(95)<1000'],
        'http_req_duration{kind:write}': ['p(95)<2000'],
    },
};

const json = { 'Content-Type': 'application/json' };
const auth = { ...json, 'X-Api-Key': __ENV.API_KEY || 'chave-local-dev' };
const pick = (list) => list[Math.floor(Math.random() * list.length)];

function call(method, url, body, headers, expected, kind) {
    const response = http.request(method, url, body, {
        headers,
        tags: { kind, name: `${method} ${kind}` },
        responseCallback: http.expectedStatuses(...expected),
    });

    if (response.status >= 500 || response.status === 0) {
        serverErrors.add(1);
    }

    check(response, { 'status esperado': (r) => expected.includes(r.status) });

    return response;
}

function read() {
    const url = pick([
        `${BASE}?per_page=50`,
        `${BASE}?status=NEW&per_page=50`,
        `${BASE}?source=INSTAGRAM&page=3&per_page=20`,
        `${BASE}?search=silva&per_page=20`,
        `${BASE}/${1 + Math.floor(Math.random() * 5000)}`,
    ]);

    call('GET', url, null, {}, [200, 404], 'read');
}

function write() {
    const email = `carga-${__VU}-${__ITER}-${Date.now()}@example.com`;
    const created = call('POST', BASE, JSON.stringify({ name: 'Lead de Carga', email, source: 'WEBSITE' }), auth, [201], 'write');

    if (created.status !== 201) {
        return;
    }

    const url = `${BASE}/${created.json('id')}`;
    call('PUT', url, JSON.stringify({ status: 'CONTACTED', notes: 'Retornar amanhã' }), auth, [200], 'write');
    call('DELETE', url, null, auth, [200], 'write');
}

// Entradas hostis: o sistema precisa recusar sem cair
function abuse() {
    pick([
        () => call('POST', BASE, '{"name":', auth, [400], 'abuse'),
        () => call('POST', BASE, JSON.stringify({ name: '<script>x</script>', email: 'x', source: 'X' }), auth, [422], 'abuse'),
        () => call('POST', BASE, JSON.stringify({ notes: 'a'.repeat(70000) }), auth, [413], 'abuse'),
        () => call('DELETE', `${BASE}/1`, null, { ...json, 'X-Api-Key': 'errada' }, [401], 'abuse'),
        () => call('GET', `${BASE}?search[]=a`, null, {}, [422], 'abuse'),
        () => call('PATCH', BASE, null, {}, [405], 'abuse'),
    ])();
}

export default function () {
    const dice = Math.random();

    if (dice < 0.75) {
        read();
    } else if (dice < 0.9) {
        write();
    } else {
        abuse();
    }
}
