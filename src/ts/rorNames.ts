/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

export type RorAssociation = {
  // null for instance associations in a batch response
  teams_id?: number | null;
  ror: string;
  created_at: string;
};

type RorName = {
  types: string[];
  value: string;
};

type RorOrganization = {
  id: string;
  names?: RorName[];
};

// the ROR API returns 20 organizations per page, so a query with more ids would need pagination
const BATCH_SIZE = 20;
// lets every component mounted during the same page load add its lookups to the same batch
const BATCH_DELAY_MS = 20;

// shared across all Rors components of the page, so a ROR is only looked up once
const rorNamesCache = new Map<string, Promise<string>>();
const pendingLookups = new Map<string, (name: string) => void>();
let flushTimer: ReturnType<typeof setTimeout> | null = null;

function getDisplayName(organization: RorOrganization): string | undefined {
  return organization.names?.find(name => name.types.includes('ror_display'))?.value
    ?? organization.names?.[0]?.value;
}

// ids are full urls in the ROR index, and : and / are reserved characters in the advanced query syntax
function escapeRorId(ror: string): string {
  return `https://ror.org/${ror}`.replace(/[\\/:]/g, '\\$&');
}

async function fetchRorNames(rors: string[]): Promise<Map<string, string>> {
  const names = new Map<string, string>();
  const query = `id:(${rors.map(escapeRorId).join(' OR ')})`;
  try {
    const response = await fetch(`https://api.ror.org/v2/organizations?query.advanced=${encodeURIComponent(query)}`, {
      headers: {
        Accept: 'application/json',
      },
    });
    if (!response.ok) {
      return names;
    }
    const data: { items?: RorOrganization[] } = await response.json();
    data.items?.forEach(organization => {
      const name = getDisplayName(organization);
      if (name) {
        names.set(organization.id.replace(/^https:\/\/ror\.org\//, ''), name);
      }
    });
  } catch {
    // unknown names fall back to the ROR itself
  }
  return names;
}

function flushLookups(): void {
  flushTimer = null;
  const lookups = new Map(pendingLookups);
  pendingLookups.clear();
  const rors = [...lookups.keys()];

  for (let i = 0; i < rors.length; i += BATCH_SIZE) {
    const chunk = rors.slice(i, i + BATCH_SIZE);
    void fetchRorNames(chunk).then(names => {
      chunk.forEach(ror => lookups.get(ror)?.(names.get(ror) ?? ror));
    });
  }
}

export function translateRor(ror: string): Promise<string> {
  const cached = rorNamesCache.get(ror);
  if (cached) {
    return cached;
  }
  const name = new Promise<string>(resolve => {
    pendingLookups.set(ror, resolve);
  });
  rorNamesCache.set(ror, name);
  if (flushTimer === null) {
    flushTimer = setTimeout(flushLookups, BATCH_DELAY_MS);
  }
  return name;
}
