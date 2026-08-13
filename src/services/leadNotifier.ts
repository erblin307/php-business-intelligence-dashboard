/**
 * Njoftimi i ekipit kur zbulohet një lead.
 *
 * KUJDES: ky është një implementim bazë. `notifyLead` dërgon lead-in te një
 * webhook nëse `ECHONIX_LEAD_WEBHOOK_URL` është konfiguruar, përndryshe vetëm
 * e logon. Zëvendësoje trupin e funksionit me integrimin real (email, CRM,
 * Slack, DB) — ndërfaqja `Lead` / `LeadNotifier` nuk ka nevojë të ndryshojë.
 */

export interface Lead {
  /** Emri i vizitorit, kur e ka dhënë. */
  name?: string;
  /** Email ose telefon — të paktën njëra prej tyre. */
  contact: string;
  /** Përshkrim i shkurtër i nevojës së klientit. */
  need: string;
  /** Buxheti i përmendur, ashtu siç e ka thënë vizitori. */
  budget?: string;
  /** Afati i përmendur, ashtu siç e ka thënë vizitori. */
  timeline?: string;
  /** Gjuha e bisedës. */
  language?: 'sq' | 'en' | 'de';
  /** ID e sesionit/vizitorit që gjeneroi lead-in. */
  userId: string;
  /**
   * `tool` = modeli e identifikoi vetë qëllimin serioz dhe thirri tool-in.
   * `heuristic` = u gjet email/telefon në bisedë pa thirrje tool-i.
   */
  source: 'tool' | 'heuristic';
  /** Momenti i zbulimit (ISO 8601). */
  detectedAt: string;
}

export type LeadNotifier = (lead: Lead) => Promise<void>;

/**
 * Dërgon lead-in te ekipi. Nuk hedh exception: dështimi i njoftimit nuk duhet
 * ta prishë përgjigjen që po i kthehet vizitorit.
 */
export const notifyLead: LeadNotifier = async (lead: Lead): Promise<void> => {
  const webhookUrl = process.env.ECHONIX_LEAD_WEBHOOK_URL;

  if (!webhookUrl) {
    console.info('[leadNotifier] Lead i ri (webhook i pakonfiguruar):', lead);
    return;
  }

  try {
    const response = await fetch(webhookUrl, {
      method: 'POST',
      headers: { 'content-type': 'application/json' },
      body: JSON.stringify(lead),
      signal: AbortSignal.timeout(5_000),
    });

    if (!response.ok) {
      console.error(
        `[leadNotifier] Webhook u përgjigj me ${response.status} ${response.statusText}`,
      );
    }
  } catch (error) {
    console.error('[leadNotifier] Dërgimi i lead-it dështoi:', error);
  }
};

export default notifyLead;
