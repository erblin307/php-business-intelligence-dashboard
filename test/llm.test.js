/**
 * Smoke tests për shërbimin LLM, me një klient Claude të rremë (pa API key,
 * pa rrjet). Ekzekutimi: `npm test` (bën build dhe pastaj `node --test`).
 */

const test = require('node:test');
const assert = require('node:assert');

const {
  LlmService,
  extractContacts,
  FALLBACK_MESSAGES,
} = require('../dist/services/llm.js');
const { RateLimiter } = require('../dist/services/rateLimiter.js');

const USAGE = { input_tokens: 10, output_tokens: 5 };
const text = (value) => ({ type: 'text', text: value, citations: null });

function reply(content, stopReason = 'end_turn') {
  return {
    id: 'msg_test',
    type: 'message',
    role: 'assistant',
    model: 'claude-sonnet-4-6',
    content,
    stop_reason: stopReason,
    stop_sequence: null,
    usage: USAGE,
  };
}

/** Klient i rremë: kthen përgjigjet e radhitura dhe regjistron parametrat. */
function fakeClient(responses) {
  const calls = [];
  return {
    calls,
    messages: {
      create: async (params) => {
        calls.push(params);
        const next = responses.shift();
        if (next instanceof Error) throw next;
        return next;
      },
    },
  };
}

function service(client, leads) {
  return new LlmService({
    client,
    rateLimiter: new RateLimiter({ maxRequests: 3, windowMs: 60_000 }),
    leadNotifier: async (lead) => {
      leads.push(lead);
    },
  });
}

test('dërgon model, system prompt dhe tool-in e duhur', async () => {
  const client = fakeClient([reply([text('Përshëndetje!')])]);
  const result = await service(client, []).chat({
    userId: 'u1',
    message: "Ç'shërbime ofroni?",
  });

  assert.equal(result.reply, 'Përshëndetje!');
  assert.equal(result.lead, null);
  assert.equal(result.history.length, 2);
  assert.deepEqual(result.usage, { inputTokens: 10, outputTokens: 5 });

  const params = client.calls[0];
  assert.equal(params.model, 'claude-sonnet-4-6');
  assert.deepEqual(params.thinking, { type: 'disabled' });
  assert.deepEqual(params.output_config, { effort: 'low' });
  assert.equal(params.tools[0].name, 'capture_lead');
  assert.ok(params.system.startsWith('Ti je asistenti virtual i Echonix IT'));
});

test('thirrja e capture_lead njofton ekipin dhe kthen tool_result', async () => {
  const client = fakeClient([
    reply(
      [
        text('Faleminderit!'),
        {
          type: 'tool_use',
          id: 'toolu_1',
          name: 'capture_lead',
          input: {
            name: 'Arben',
            contact: 'arben@firma.al',
            need: 'CRM me AI',
            budget: '10k EUR',
            language: 'sq',
          },
        },
      ],
      'tool_use',
    ),
    reply([text('Ekipi do të të kontaktojë së shpejti.')]),
  ]);
  const leads = [];

  const result = await service(client, leads).chat({
    userId: 'u2',
    message: 'Duam një CRM, arben@firma.al',
  });

  assert.equal(leads.length, 1);
  assert.equal(leads[0].source, 'tool');
  assert.equal(leads[0].contact, 'arben@firma.al');
  assert.equal(leads[0].name, 'Arben');
  assert.equal(leads[0].userId, 'u2');
  assert.equal(result.leadNotified, true);
  assert.equal(result.usage.inputTokens, 20);

  const toolResult = client.calls[1].messages.at(-1).content[0];
  assert.equal(toolResult.type, 'tool_result');
  assert.equal(toolResult.tool_use_id, 'toolu_1');
  assert.equal(toolResult.is_error, false);
});

test('email në bisedë prodhon lead edhe pa thirrje tool-i', async () => {
  const client = fakeClient([reply([text('Faleminderit.')])]);
  const leads = [];

  const result = await service(client, leads).chat({
    userId: 'u3',
    message: 'Kontaktomëni te ana.k@shembull.com',
    history: [
      { role: 'user', content: 'Kam nevojë për një app mobile' },
      { role: 'assistant', content: 'Sigurisht.' },
    ],
  });

  assert.equal(result.lead.source, 'heuristic');
  assert.equal(result.lead.contact, 'ana.k@shembull.com');
  assert.ok(result.lead.need.includes('app mobile'));
  assert.equal(leads.length, 1);
});

test('leadAlreadyNotified pengon njoftimin e dyfishtë', async () => {
  const client = fakeClient([reply([text('Ok.')]), reply([text('Ok.')])]);
  const leads = [];
  const llm = service(client, leads);

  const first = await llm.chat({ userId: 'u4', message: 'Numri im +355 68 234 5678' });
  assert.equal(first.leadNotified, true);
  assert.equal(first.lead.contact.replace(/\D/g, ''), '355682345678');

  const second = await llm.chat({
    userId: 'u4',
    message: 'Numri im +355 68 234 5678',
    leadAlreadyNotified: true,
  });
  assert.equal(second.leadNotified, false);
  assert.equal(leads.length, 1);
});

test('dështimi i API-së kthen fallback shqip pa hedhur exception', async () => {
  const client = fakeClient([new Error('boom')]);
  const leads = [];

  const result = await service(client, leads).chat({ userId: 'u5', message: 'Përshëndetje' });

  assert.equal(result.error, 'api_error');
  assert.equal(result.reply, FALLBACK_MESSAGES.apiError);
  assert.equal(result.history.length, 0);
  assert.equal(leads.length, 0);
});

test('rate-limit bllokon userin e tepërt, jo të tjerët', async () => {
  const client = fakeClient([
    reply([text('a')]),
    reply([text('b')]),
    reply([text('c')]),
    reply([text('d')]),
  ]);
  const llm = service(client, []);

  for (let i = 0; i < 3; i++) {
    const ok = await llm.chat({ userId: 'u6', message: 'hi' });
    assert.equal(ok.error, undefined);
  }

  const blocked = await llm.chat({ userId: 'u6', message: 'hi' });
  assert.equal(blocked.error, 'rate_limited');
  assert.match(blocked.reply, /Prit rreth \d+ sekonda/);

  const otherUser = await llm.chat({ userId: 'u7', message: 'hi' });
  assert.equal(otherUser.error, undefined);
});

test('mesazhi bosh kthen kërkesë sqarimi', async () => {
  const result = await service(fakeClient([]), []).chat({ userId: 'u8', message: '   ' });
  assert.equal(result.error, 'empty_message');
  assert.equal(result.reply, FALLBACK_MESSAGES.emptyMessage);
});

test('historiku normalizohet që të fillojë me rol user', async () => {
  const client = fakeClient([reply([text('ok')])]);

  await service(client, []).chat({
    userId: 'u9',
    message: 'pyetje',
    history: [
      { role: 'assistant', content: 'Mirësevini!' },
      { role: 'user', content: "ç'kemi" },
    ],
  });

  assert.equal(client.calls[0].messages[0].role, 'user');
  assert.equal(client.calls[0].messages.length, 2);
});

test('extractContacts nuk kap vite, versione apo shifra emaili', () => {
  assert.deepEqual(extractContacts('viti 2024, versioni 1.2.3, çmimi 5000').phones, []);
  assert.deepEqual(extractContacts('user12345678@mail.com').phones, []);
  assert.deepEqual(extractContacts('shkruaj te a@b.co').emails, ['a@b.co']);
  assert.deepEqual(extractContacts('tel: 0044 20 7946 0958').phones, ['0044 20 7946 0958']);
});
