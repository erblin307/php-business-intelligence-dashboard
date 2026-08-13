/**
 * Rate-limiting bazë për user: sliding window në memorie.
 *
 * Mjafton për një proces të vetëm (një instancë Node). Për disa instanca ose
 * për deploy serverless, zëvendëso `RateLimiter` me një implementim mbi Redis —
 * ndërfaqja publike (`check`) mbetet e njëjtë.
 */

export interface RateLimitResult {
  /** `true` nëse kërkesa lejohet dhe u regjistrua në dritare. */
  allowed: boolean;
  /** Sa kërkesa mbeten brenda dritares aktuale. */
  remaining: number;
  /** Sekonda deri sa vendi më i vjetër të lirohet (0 kur lejohet). */
  retryAfterSeconds: number;
}

export interface RateLimiterOptions {
  /** Numri maksimal i mesazheve për user brenda dritares. */
  maxRequests?: number;
  /** Gjatësia e dritares në milisekonda. */
  windowMs?: number;
}

export class RateLimiter {
  private readonly maxRequests: number;
  private readonly windowMs: number;
  private readonly hits = new Map<string, number[]>();

  constructor(options: RateLimiterOptions = {}) {
    this.maxRequests = options.maxRequests ?? 10;
    this.windowMs = options.windowMs ?? 60_000;
  }

  /**
   * Regjistron një kërkesë për `userId` nëse ka vend brenda dritares.
   * Kur kthen `allowed: false`, kërkesa NUK regjistrohet — pra një user i
   * bllokuar nuk e zgjat vetë dënimin duke provuar sërish.
   */
  check(userId: string): RateLimitResult {
    const now = Date.now();
    const cutoff = now - this.windowMs;

    const timestamps = (this.hits.get(userId) ?? []).filter((t) => t > cutoff);

    if (timestamps.length >= this.maxRequests) {
      this.hits.set(userId, timestamps);
      const oldest = timestamps[0] ?? now;
      const retryAfterMs = Math.max(0, oldest + this.windowMs - now);
      return {
        allowed: false,
        remaining: 0,
        retryAfterSeconds: Math.max(1, Math.ceil(retryAfterMs / 1000)),
      };
    }

    timestamps.push(now);
    this.hits.set(userId, timestamps);

    return {
      allowed: true,
      remaining: this.maxRequests - timestamps.length,
      retryAfterSeconds: 0,
    };
  }

  /** Pastron rekordet e skaduara. Thirre periodikisht në procese jetëgjata. */
  sweep(): void {
    const cutoff = Date.now() - this.windowMs;
    for (const [userId, timestamps] of this.hits) {
      const fresh = timestamps.filter((t) => t > cutoff);
      if (fresh.length === 0) {
        this.hits.delete(userId);
      } else {
        this.hits.set(userId, fresh);
      }
    }
  }

  /** Hiq limitet për një user (ose për të gjithë kur `userId` mungon). */
  reset(userId?: string): void {
    if (userId === undefined) {
      this.hits.clear();
    } else {
      this.hits.delete(userId);
    }
  }
}

export default RateLimiter;
