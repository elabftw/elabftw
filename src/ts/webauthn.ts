/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { on } from './handlers';
import { notify } from './notify';

/**
 * WebAuthn/FIDO2 second factor: the server gives the options for navigator.credentials in a data attribute,
 * with binary values encoded as base64url. The response goes back in the hidden input of the closest form.
 */

function fromBase64Url(value: string): ArrayBuffer {
  const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
  const binary = atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '='));
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) {
    bytes[i] = binary.charCodeAt(i);
  }
  return bytes.buffer;
}

function toBase64Url(buffer: ArrayBuffer | null): string | null {
  if (!buffer) {
    return null;
  }
  let binary = '';
  new Uint8Array(buffer).forEach(byte => binary += String.fromCharCode(byte));
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

interface EncodedCredentialDescriptor {
  id: string;
  type: string;
  transports?: string[];
}

function decodeDescriptors(list?: EncodedCredentialDescriptor[]): PublicKeyCredentialDescriptor[] | undefined {
  return list?.map(item => ({
    ...item,
    type: 'public-key',
    id: fromBase64Url(item.id),
    transports: item.transports as AuthenticatorTransport[],
  }));
}

function getArgs(el: HTMLElement) {
  if (!window.PublicKeyCredential || !navigator.credentials) {
    throw new Error('webauthn-unsupported');
  }
  return JSON.parse(el.dataset.webauthnArgs);
}

function submitResponse(el: HTMLElement, payload: Record<string, string | null>): void {
  const form = el.closest('form');
  const input = form.querySelector('input[name="webauthn_response"]') as HTMLInputElement;
  input.value = JSON.stringify(payload);
  form.submit();
}

function handleError(error: Error): void {
  console.error(error);
  notify.error(error.message === 'webauthn-unsupported' ? 'webauthn-unsupported' : 'webauthn-error');
}

on('webauthn-get', async (el: HTMLElement, event: Event) => {
  // the button is a submit button (forms need one), but the form is only sent once the authenticator answered
  event.preventDefault();
  try {
    const args = getArgs(el);
    const publicKey: PublicKeyCredentialRequestOptions = {
      ...args.publicKey,
      challenge: fromBase64Url(args.publicKey.challenge),
      allowCredentials: decodeDescriptors(args.publicKey.allowCredentials),
    };
    const credential = await navigator.credentials.get({ publicKey }) as PublicKeyCredential;
    const response = credential.response as AuthenticatorAssertionResponse;
    submitResponse(el, {
      id: toBase64Url(credential.rawId),
      clientDataJSON: toBase64Url(response.clientDataJSON),
      authenticatorData: toBase64Url(response.authenticatorData),
      signature: toBase64Url(response.signature),
      userHandle: toBase64Url(response.userHandle),
    });
  } catch (error) {
    handleError(error);
  }
});

on('webauthn-create', async (el: HTMLElement, event: Event) => {
  // the button is a submit button (forms need one), but the form is only sent once the authenticator answered
  event.preventDefault();
  try {
    const args = getArgs(el);
    const publicKey: PublicKeyCredentialCreationOptions = {
      ...args.publicKey,
      challenge: fromBase64Url(args.publicKey.challenge),
      user: {
        ...args.publicKey.user,
        id: fromBase64Url(args.publicKey.user.id),
      },
      excludeCredentials: decodeDescriptors(args.publicKey.excludeCredentials),
    };
    const credential = await navigator.credentials.create({ publicKey }) as PublicKeyCredential;
    const response = credential.response as AuthenticatorAttestationResponse;
    submitResponse(el, {
      id: toBase64Url(credential.rawId),
      clientDataJSON: toBase64Url(response.clientDataJSON),
      attestationObject: toBase64Url(response.attestationObject),
    });
  } catch (error) {
    handleError(error);
  }
});
