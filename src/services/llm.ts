/**
 * Shërbimi LLM i asistentit virtual të Echonix IT.
 *
 * Përgjegjësitë:
 *  - merr historikun e bisedës + mesazhin e ri dhe i dërgon te Claude API
 *    bashkë me `SYSTEM_PROMPT`;
 *  - zbulon nëse duhet triggeruar `leadNotifier` (thirrje tool-i nga modeli,
 *    ose email/telefon i dhënë në bisedë);
 *  - aplikon rate-limiting bazë për user;
 *  - kthen tekst gati për t'u dërguar te useri, edhe kur API dështon.
 */

import Anthropic from '@anthropic-ai/sdk';

import { SYSTEM_PROMPT } from '../config/systemPrompt';
import { notifyLead, type Lead, type LeadNotifier } from './leadNotifier';
import { RateLimiter } from './rateLimiter';

/* -------------------------------------------------------------------------- */
/* Konfigurimi                                                                 */
/* -------------------------------------------------------------------------- */

/** Modeli i kërkuar për këtë asistent. */
export const MODEL = 'claude-sonnet-4-6';

/** Tavan i fortë për output-in e një përgjigjeje. */
const MAX_TOKENS = 1024;

/**
 * `effort: 'low'` + thinking i çaktivizuar: kjo është një bisedë chat me
 * kërkesa të thjeshta, ku latenca dhe kostoja kanë më shumë peshë se thellësia
 * e arsyetimit. Sonnet 4.6 e ka default-in `high`, prandaj vendoset shprehimisht.
 */
const EFFORT = 'low' as const;

/** Sa mesazhe historiku dërgohen maksimalisht (pa llogaritur mesazhin e ri). */
const MAX_HISTORY_MESSAGES = 24;

/** Sa raunde tool-use lejohen brenda një kërkese, para se të ndalim. */
const MAX_TOOL_ROUNDS = 2;

/** Mesazhe fallback — asnjëri nuk premton diçka që nuk e dimë. */
export const FALLBACK_MESSAGES = {
  apiError:
    'Më vjen keq, kam një problem teknik për momentin dhe nuk po arrij të përgjigjem. ' +
    'Provo sërish pas pak. Nëse do, lëri këtu emrin dhe kontaktin tënd dhe ekipi i ' +
    'Echonix IT do të të kontaktojë.',
  emptyMessage: 'Nuk mora asnjë mesazh. Si mund të të ndihmoj?',
  rateLimited: (seconds: number) =>
    `Po shkruan pak shpejt. Prit rreth ${seconds} sekonda dhe provo sërish.`,
} as const;

/* -------------------------------------------------------------------------- */
/* Tipet publike                                                               */
/* -------------------------------------------------------------------------- */

export interface ChatMessage {
  role: 'user' | 'assistant';
  content: string;
}

export interface ChatRequest {
  /** ID e vizitorit ose e sesionit — çelësi i rate-limit-it. */
  userId: string;
  /** Mesazhi i ri i userit. */
  message: string;
  /** Historiku i bisedës, nga më i vjetri te më i riu. */
  history?: ChatMessage[];
  /**
   * Vendose `true` nëse ekipi është njoftuar tashmë për këtë sesion, që të mos
   * dërgohen njoftime të dyfishta për të njëjtin vizitor.
   */
  leadAlreadyNotified?: boolean;
}

export type ChatErrorCode = 'empty_message' | 'rate_limited' | 'api_error';

export interface ChatResult {
  /** Teksti gati për t'u dërguar te useri (kurrë bosh). */
  reply: string;
  /** Historiku i përditësuar, gati për kërkesën e radhës. */
  history: ChatMessage[];
  /** Lead-i i zbuluar në këtë kërkesë, ose `null`. */
  lead: Lead | null;
  /** `true` nëse `leadNotifier` u thirr gjatë kësaj kërkese. */
  leadNotified: boolean;
  /** Prania e kodit tregon se përgjigja është fallback, jo output i modelit. */
  error?: ChatErrorCode;
  usage?: { inputTokens: number; outputTokens: number };
}

export interface LlmServiceOptions {
  client?: Anthropic;
  rateLimiter?: RateLimiter;
  leadNotifier?: LeadNotifier;
  model?: string;
  maxTokens?: number;
}

/* -------------------------------------------------------------------------- */
/* Tool-i i lead-eve                                                           */
/* -------------------------------------------------------------------------- */

/**
 * Kur ta thërrasë tool-in përshkruhet këtu, jo në system prompt: përshkrimi i
 * tool-it është vendi ku modeli e lexon kushtin e thirrjes.
 */
const CAPTURE_LEAD_TOOL: Anthropic.Tool = {
  name: 'capture_lead',
  description:
    'Regjistro një lead dhe njofto ekipin e shitjeve të Echonix IT. Thirre këtë tool ' +
    'sapo vizitori tregon qëllim serioz blerjeje ose kontraktimi DHE ka dhënë të paktën ' +
    'një mënyrë kontakti (email ose numër telefoni). Mos e thirr për pyetje thjesht ' +
    'informative, dhe mos e thirr dy herë për të njëjtin kontakt brenda së njëjtës bisedë. ' +
    'Plotëso vetëm fusha që vizitori i ka thënë vetë — mos hamendëso. Pas thirrjes, ' +
    'konfirmoji vizitorit shkurt se ekipi do ta kontaktojë.',
  input_schema: {
    type: 'object',
    properties: {
      name: {
        type: 'string',
        description: 'Emri i vizitorit, ashtu siç e ka dhënë.',
      },
      contact: {
        type: 'string',
        description: 'Email ose numër telefoni, ashtu siç e ka shkruar vizitori.',
      },
      need: {
        type: 'string',
        description:
          'Përshkrim i shkurtër (1-2 fjali) i problemit ose projektit që kërkon vizitori.',
      },
      budget: {
        type: 'string',
        description: 'Buxheti i përmendur nga vizitori. Lëre bosh nëse nuk e ka thënë.',
      },
      timeline: {
        type: 'string',
        description: 'Afati i përmendur nga vizitori. Lëre bosh nëse nuk e ka thënë.',
      },
      language: {
        type: 'string',
        enum: ['sq', 'en', 'de'],
        description: 'Gjuha në të cilën po zhvillohet biseda.',
      },
    },
    required: ['contact', 'need'],
  },
};

interface CaptureLeadInput {
  name?: string;
  contact?: string;
  need?: string;
  budget?: string;
  timeline?: string;
  language?: 'sq' | 'en' | 'de';
}

/* -------------------------------------------------------------------------- */
/* Zbulimi i kontakteve                                                        */
/* -------------------------------------------------------------------------- */

const EMAIL_RE = /[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/g;
const PHONE_RE = /(?:\+|00)?\d[\d\s().-]{6,20}\d/g;

/**
 * Nxjerr email-e dhe numra telefoni nga një tekst. Numrat kërkojnë 8-15 shifra
 * që të mos kapen vite, çmime apo numra versionesh.
 */
export function extractContacts(text: string): { emails: string[]; phones: string[] } {
  const emails = Array.from(new Set(text.match(EMAIL_RE) ?? []));

  // Hiqi email-et para se të kërkojmë telefona, që të mos kapen shifrat brenda tyre.
  const withoutEmails = text.replace(EMAIL_RE, ' ');
  const phones = Array.from(
    new Set(
      (withoutEmails.match(PHONE_RE) ?? [])
        .map((candidate) => candidate.trim())
        .filter((candidate) => {
          const digits = candidate.replace(/\D/g, '').length;
          return digits >= 8 && digits <= 15;
        }),
    ),
  );

  return { emails, phones };
}

/* -------------------------------------------------------------------------- */
/* Shërbimi                                                                    */
/* -------------------------------------------------------------------------- */

let defaultClient: Anthropic | null = null;

/** Klienti krijohet me vonesë, që import-i i modulit të mos kërkojë API key. */
function getDefaultClient(): Anthropic {
  defaultClient ??= new Anthropic({ apiKey: process.env.ANTHROPIC_API_KEY });
  return defaultClient;
}

const defaultRateLimiter = new RateLimiter({
  maxRequests: Number(process.env.ECHONIX_RATE_LIMIT_PER_MINUTE ?? 10),
  windowMs: 60_000,
});

export class LlmService {
  private readonly client: Anthropic;
  private readonly rateLimiter: RateLimiter;
  private readonly leadNotifier: LeadNotifier;
  private readonly model: string;
  private readonly maxTokens: number;

  constructor(options: LlmServiceOptions = {}) {
    this.client = options.client ?? getDefaultClient();
    this.rateLimiter = options.rateLimiter ?? defaultRateLimiter;
    this.leadNotifier = options.leadNotifier ?? notifyLead;
    this.model = options.model ?? MODEL;
    this.maxTokens = options.maxTokens ?? MAX_TOKENS;
  }

  /**
   * Përpunon një mesazh të vetëm të userit dhe kthen përgjigjen e asistentit.
   * Nuk hedh exception: gabimet kthehen si `error` + tekst fallback.
   */
  async chat(request: ChatRequest): Promise<ChatResult> {
    const history = request.history ?? [];
    const message = request.message?.trim() ?? '';

    if (message.length === 0) {
      return {
        reply: FALLBACK_MESSAGES.emptyMessage,
        history,
        lead: null,
        leadNotified: false,
        error: 'empty_message',
      };
    }

    const limit = this.rateLimiter.check(request.userId);
    if (!limit.allowed) {
      return {
        reply: FALLBACK_MESSAGES.rateLimited(limit.retryAfterSeconds),
        history,
        lead: null,
        leadNotified: false,
        error: 'rate_limited',
      };
    }

    const apiMessages: Anthropic.MessageParam[] = [
      ...trimHistory(history).map(
        (entry): Anthropic.MessageParam => ({ role: entry.role, content: entry.content }),
      ),
      { role: 'user', content: message },
    ];

    let lead: Lead | null = null;
    let inputTokens = 0;
    let outputTokens = 0;
    let response: Anthropic.Message;

    try {
      for (let round = 0; ; round++) {
        response = await this.client.messages.create({
          model: this.model,
          max_tokens: this.maxTokens,
          // System prompt-i është nën minimumin e cache-imit (1024 token për
          // Sonnet 4.6), prandaj `cache_control` nuk do të kishte efekt.
          system: SYSTEM_PROMPT,
          thinking: { type: 'disabled' },
          output_config: { effort: EFFORT },
          tools: [CAPTURE_LEAD_TOOL],
          messages: apiMessages,
        });

        inputTokens += response.usage.input_tokens;
        outputTokens += response.usage.output_tokens;

        if (response.stop_reason !== 'tool_use' || round >= MAX_TOOL_ROUNDS) {
          break;
        }

        const toolResults: Anthropic.ToolResultBlockParam[] = [];

        for (const block of response.content) {
          if (block.type !== 'tool_use' || block.name !== CAPTURE_LEAD_TOOL.name) {
            continue;
          }

          lead ??= buildLeadFromToolInput(block.input, request.userId);
          toolResults.push({
            type: 'tool_result',
            tool_use_id: block.id,
            content: lead
              ? 'Lead-i u regjistrua dhe ekipi u njoftua.'
              : 'Lead-i nuk u regjistrua: mungon kontakti ose përshkrimi i nevojës.',
            is_error: lead === null,
          });
        }

        if (toolResults.length === 0) {
          break;
        }

        apiMessages.push({ role: 'assistant', content: response.content });
        apiMessages.push({ role: 'user', content: toolResults });
      }
    } catch (error) {
      logApiError(error);
      return {
        reply: FALLBACK_MESSAGES.apiError,
        history,
        lead: null,
        leadNotified: false,
        error: 'api_error',
      };
    }

    // Nëse modeli nuk e thirri tool-in, po vizitori ka lënë email/telefon në
    // bisedë, lead-i ndërtohet nga vetë teksti i userit.
    lead ??= buildLeadFromConversation(history, message, request.userId);

    const reply = extractText(response) || FALLBACK_MESSAGES.apiError;

    let leadNotified = false;
    if (lead !== null && request.leadAlreadyNotified !== true) {
      try {
        await this.leadNotifier(lead);
        leadNotified = true;
      } catch (error) {
        // `notifyLead` nuk hedh exception, por një notifier i injektuar mund ta bëjë.
        console.error('[llm] Njoftimi i lead-it dështoi:', error);
      }
    }

    return {
      reply,
      history: [
        ...history,
        { role: 'user', content: message },
        { role: 'assistant', content: reply },
      ],
      lead,
      leadNotified,
      usage: { inputTokens, outputTokens },
    };
  }
}

/** Instanca e paracaktuar — mjafton për shumicën e thirrjeve. */
export const llmService = new LlmService();

/** Shkurtore mbi `llmService.chat`. */
export function chat(request: ChatRequest): Promise<ChatResult> {
  return llmService.chat(request);
}

/* -------------------------------------------------------------------------- */
/* Ndihmësit                                                                   */
/* -------------------------------------------------------------------------- */

/**
 * Mban vetëm mesazhet e fundit dhe siguron që historiku të fillojë me `user`,
 * sepse API-ja nuk e pranon një mesazh të parë me rol `assistant`.
 */
function trimHistory(history: ChatMessage[]): ChatMessage[] {
  const recent = history
    .filter((entry) => entry.content.trim().length > 0)
    .slice(-MAX_HISTORY_MESSAGES);

  const firstUserIndex = recent.findIndex((entry) => entry.role === 'user');
  return firstUserIndex === -1 ? [] : recent.slice(firstUserIndex);
}

/** Bashkon të gjitha blloqet e tekstit të përgjigjes në një string. */
function extractText(message: Anthropic.Message): string {
  return message.content
    .filter((block): block is Anthropic.TextBlock => block.type === 'text')
    .map((block) => block.text.trim())
    .filter((text) => text.length > 0)
    .join('\n\n');
}

/** Ndërton një lead nga input-i i tool-it; `null` nëse mungojnë fushat kyçe. */
function buildLeadFromToolInput(input: unknown, userId: string): Lead | null {
  if (typeof input !== 'object' || input === null) {
    return null;
  }

  const data = input as CaptureLeadInput;
  const contact = data.contact?.trim();
  const need = data.need?.trim();

  if (!contact || !need) {
    return null;
  }

  return {
    name: data.name?.trim() || undefined,
    contact,
    need,
    budget: data.budget?.trim() || undefined,
    timeline: data.timeline?.trim() || undefined,
    language: data.language,
    userId,
    source: 'tool',
    detectedAt: new Date().toISOString(),
  };
}

/**
 * Fallback: kërkon email/telefon në mesazhet e userit. Përdoret kur modeli nuk
 * e thirri tool-in, që një kontakt i lënë në bisedë të mos humbasë.
 */
function buildLeadFromConversation(
  history: ChatMessage[],
  message: string,
  userId: string,
): Lead | null {
  const userTurns = [...history.filter((entry) => entry.role === 'user'), {
    role: 'user' as const,
    content: message,
  }];

  const { emails, phones } = extractContacts(userTurns.map((entry) => entry.content).join('\n'));
  const contact = emails[0] ?? phones[0];

  if (contact === undefined) {
    return null;
  }

  const need =
    userTurns
      .map((entry) => entry.content.trim())
      .filter((content) => content.length > 0 && !content.includes(contact))
      .slice(-2)
      .join(' ') || message;

  return {
    contact,
    need,
    userId,
    source: 'heuristic',
    detectedAt: new Date().toISOString(),
  };
}

/** Log-im i tipizuar i gabimeve të API-së — pa string-matching mbi mesazhe. */
function logApiError(error: unknown): void {
  if (error instanceof Anthropic.RateLimitError) {
    console.error('[llm] Rate limit nga Claude API (429).');
  } else if (error instanceof Anthropic.AuthenticationError) {
    console.error('[llm] ANTHROPIC_API_KEY mungon ose është i pavlefshëm (401).');
  } else if (error instanceof Anthropic.NotFoundError) {
    console.error(`[llm] Model i panjohur ose endpoint i gabuar (404): ${MODEL}`);
  } else if (error instanceof Anthropic.APIConnectionError) {
    console.error('[llm] Lidhja me Claude API dështoi:', error.message);
  } else if (error instanceof Anthropic.APIError) {
    console.error(`[llm] Claude API ktheu ${error.status} (${error.type}):`, error.message);
  } else {
    console.error('[llm] Gabim i papritur:', error);
  }
}

export default llmService;
