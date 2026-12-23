// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The learner's wallet section on their certificate (board LqLlCertificaat):
 * who sees it, which state it shows, where "Naar wallet" and "Nieuwe code
 * maken" post, and the path of the drawn QR code.
 *
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
 */

import { encodeQr } from './qr.js'

/**
 * The learniq endpoint the holder posts to for a (new) wallet code.
 *
 * @param {string} credentialId The credential uuid.
 * @return {string} The app-relative URL (POST).
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-starts-the-wallet-offer
 */
export function walletOfferUrl(credentialId) {
	return `/apps/learniq/api/credentials/${encodeURIComponent(credentialId)}/wallet-offer`
}

/**
 * Whether the signed-in user holds the certificate. Staff never see the section.
 *
 * @param {string} learnerUserId The credential's learnerUserId.
 * @param {string} uid The signed-in user's uid.
 * @return {boolean} True for the holder only.
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
 */
export function isHolder(learnerUserId, uid) {
	return typeof uid === 'string' && uid !== '' && learnerUserId === uid
}

/**
 * The state the section draws.
 *
 * `open` while a link is there (also after an earlier claim, once a new code
 * was made), `claimed` once the wallet collected it, else `none`.
 *
 * @param {object} offer The offer fields of the credential.
 * @param {string|null} [offer.walletOfferUri] The link a wallet app opens.
 * @param {string|null} [offer.walletOfferStatus] offered, claimed or revoked.
 * @return {'open'|'claimed'|'none'} The state.
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
 */
export function walletOfferState(offer) {
	if (typeof offer?.walletOfferUri === 'string' && offer.walletOfferUri !== '') {
		return 'open'
	}
	if (offer?.walletOfferStatus === 'claimed') {
		return 'claimed'
	}
	return 'none'
}

/**
 * Whether the certificate may still go to a wallet: only while it is issued.
 *
 * @param {string} lifecycle The credential's lifecycle.
 * @return {boolean} True while issued.
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-starts-the-wallet-offer
 */
export function canOffer(lifecycle) {
	return lifecycle === 'issued'
}

/**
 * The QR code of a link, as an SVG path of dark modules inside a four-module
 * quiet zone, or null when the link does not encode.
 *
 * @param {string} value The link.
 * @return {{side: number, path: string}|null} The viewBox side and the path.
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
 */
export function qrDrawing(value) {
	const symbol = value ? encodeQr(value) : null
	if (!symbol) {
		return null
	}
	const parts = []
	symbol.modules.forEach((row, r) => {
		let c = 0
		while (c < row.length) {
			if (!row[c]) {
				c++
				continue
			}
			const from = c
			while (c < row.length && row[c]) {
				c++
			}
			parts.push(`M${from + 4} ${r + 4}h${c - from}v1h-${c - from}z`)
		}
	})
	return { side: symbol.size + 8, path: parts.join('') }
}

/**
 * The sentence to show for a refused request: the server's own message, else
 * the fallback.
 *
 * @param {object} error The axios error.
 * @param {string} fallback The sentence when the server sent none.
 * @return {string} The sentence.
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-starts-the-wallet-offer
 */
export function refusalMessage(error, fallback) {
	const message = error?.response?.data?.message
	return typeof message === 'string' && message !== '' ? message : fallback
}
