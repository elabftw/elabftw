/**
 * @copyright 2026 Deltablot
 * @license AGPL-3.0
 */
import { readStorage } from './localStorage';

export const COMPACT = 64;
export const DEFAULT = 248;
export const MIN = 216;
export const MAX = 360;
export const SNAP = 170;

export function sidebarWidthKey(userId: number): string {
  return `persistent_sidebar_width_${userId}`;
}

export function readSidebarWidth(userId: number): number {
  const value = Number(readStorage(sidebarWidthKey(userId)));
  return value === COMPACT || (value >= MIN && value <= MAX) ? value : DEFAULT;
}
