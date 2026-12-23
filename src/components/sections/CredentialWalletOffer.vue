<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 CredentialWalletOffer: "In je wallet" on the learner's own certificate
 (board LqLlCertificaat). A body section on CredentialDetail, drawn only for
 the holder. The holder makes a code ("Naar wallet") or replaces it
 ("Nieuwe code maken"); learniq runs the offer as its service account. The
 QR code is drawn in the browser: nothing goes to a QR service.

 @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
-->
<template>
	<div v-if="holder" class="wallet-offer" data-testid="credential-wallet-offer">
		<p class="wallet-offer__intro">
			{{ t('learniq', 'Show this certificate with your EUDI wallet, without paper. Scan the code with the wallet app on your phone.') }}
		</p>
		<div class="wallet-offer__body">
			<svg
				v-if="drawing"
				class="wallet-offer__qr"
				role="img"
				:aria-label="t('learniq', 'QR code for your wallet app')"
				:viewBox="`0 0 ${drawing.side} ${drawing.side}`"
				width="160"
				height="160"
				shape-rendering="crispEdges"
				data-testid="wallet-offer-qr">
				<rect :width="drawing.side" :height="drawing.side" fill="#fff" />
				<path :d="drawing.path" fill="#000" />
			</svg>
			<div class="wallet-offer__facts">
				<dl class="wallet-offer__list">
					<dt>{{ t('learniq', 'Status') }}</dt>
					<dd>
						<span class="wallet-offer__badge" :class="`wallet-offer__badge--${state}`">{{ stateLabel }}</span>
					</dd>
					<template v-if="current.walletOfferedAt">
						<dt>{{ t('learniq', 'Offered') }}</dt>
						<dd>{{ when(current.walletOfferedAt) }}</dd>
					</template>
					<template v-if="state === 'claimed' && current.walletClaimedAt">
						<dt>{{ t('learniq', 'Collected') }}</dt>
						<dd>{{ when(current.walletClaimedAt) }}</dd>
					</template>
				</dl>
				<a
					v-if="state === 'open'"
					class="wallet-offer__link"
					:href="current.walletOfferUri"
					data-testid="wallet-offer-link">{{ t('learniq', 'Open in wallet app') }}</a>
				<p v-if="state === 'none' && offerable" class="wallet-offer__hint">
					{{ t('learniq', 'Make a code and scan it with your wallet app.') }}
				</p>
				<NcNoteCard v-if="state === 'claimed'" type="info">
					{{ t('learniq', 'If the school ever revokes this certificate, the copy in your wallet is revoked too. Anyone who checks it then sees it no longer counts.') }}
				</NcNoteCard>
				<NcNoteCard v-if="!offerable" type="warning">
					{{ t('learniq', 'This certificate is no longer valid, so it cannot go to a wallet.') }}
				</NcNoteCard>
				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>
				<div v-if="offerable">
					<NcButton :disabled="busy" data-testid="wallet-offer-button" @click="makeCode">
						<template #icon>
							<NcLoadingIcon v-if="busy" :size="20" />
						</template>
						{{ state === 'none' ? t('learniq', 'To wallet') : t('learniq', 'Make a new code') }}
					</NcButton>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import {
	canOffer,
	isHolder,
	qrDrawing,
	refusalMessage,
	walletOfferState,
	walletOfferUrl,
} from '../../utils/credentialWalletOffer.js'

export default {
	name: 'CredentialWalletOffer',

	components: { NcButton, NcLoadingIcon, NcNoteCard },

	props: {
		/** Credential uuid, from the manifest's `@objectId`. */
		credentialId: { type: String, default: '' },
		/** The holder's uid, from `@object.learnerUserId`. */
		learnerUserId: { type: String, default: '' },
		/** The certificate's lifecycle, from `@object.lifecycle`. */
		lifecycle: { type: String, default: '' },
		/** From `@object.walletOfferStatus`. */
		walletOfferStatus: { type: String, default: '' },
		/** From `@object.walletOfferUri`. */
		walletOfferUri: { type: String, default: '' },
		/** From `@object.walletOfferedAt`. */
		walletOfferedAt: { type: String, default: '' },
		/** From `@object.walletClaimedAt`. */
		walletClaimedAt: { type: String, default: '' },
	},

	data() {
		return {
			busy: false,
			error: '',
			/** The offer the last "Naar wallet" answered with, over the props. */
			made: null,
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the signed-in user holds the certificate.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		holder() {
			return isHolder(this.learnerUserId, getCurrentUser()?.uid)
		},

		/**
		 * @return {object} The offer fields to draw.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		current() {
			return this.made ?? {
				walletOfferStatus: this.walletOfferStatus,
				walletOfferUri: this.walletOfferUri,
				walletOfferedAt: this.walletOfferedAt,
				walletClaimedAt: this.walletClaimedAt,
			}
		},

		/**
		 * @return {'open'|'claimed'|'none'} The state drawn.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		state() {
			return walletOfferState(this.current)
		},

		/**
		 * @return {string} The status badge.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		stateLabel() {
			return {
				open: this.t('learniq', 'Ready to scan'),
				claimed: this.t('learniq', 'In your wallet'),
				none: this.t('learniq', 'Not in your wallet yet'),
			}[this.state]
		},

		/**
		 * @return {{side: number, path: string}|null} The QR code of an open offer.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		drawing() {
			return this.state === 'open' ? qrDrawing(this.current.walletOfferUri) : null
		},

		/**
		 * @return {boolean} Whether the certificate may still go to a wallet.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-starts-the-wallet-offer
		 */
		offerable() {
			return canOffer(this.lifecycle)
		},
	},

	watch: {
		/**
		 * A reloaded page brings the stored offer; drop the one made here.
		 *
		 * @return {void}
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		walletOfferUri() {
			this.made = null
		},
	},

	methods: {
		/**
		 * Ask learniq for a (new) code and draw it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-starts-the-wallet-offer
		 */
		async makeCode() {
			this.busy = true
			this.error = ''
			try {
				const { data } = await axios.post(generateUrl(walletOfferUrl(this.credentialId)))
				this.made = data
			} catch (e) {
				this.error = refusalMessage(e, this.t('learniq', 'The wallet code could not be made. Try again later, or ask your school.'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * @param {string} value An ISO date-time.
		 * @return {string} The date and time in the user's language.
		 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
		 */
		when(value) {
			const date = new Date(value)
			return Number.isNaN(date.getTime())
				? value
				: date.toLocaleString(undefined, { dateStyle: 'long', timeStyle: 'short' })
		},
	},
}
</script>

<style scoped>
.wallet-offer {
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.wallet-offer__intro {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.wallet-offer__body {
	display: flex;
	flex-wrap: wrap;
	gap: 20px;
	align-items: flex-start;
}

.wallet-offer__qr {
	flex: none;
	display: block;
	max-inline-size: 100%;
	block-size: auto;
}

.wallet-offer__facts {
	flex: 1 1 280px;
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-inline-size: 0;
}

.wallet-offer__list {
	margin: 0;
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 8px 16px;
}

.wallet-offer__list dt {
	color: var(--color-text-maxcontrast);
}

.wallet-offer__list dd {
	margin: 0;
}

.wallet-offer__badge {
	display: inline-block;
	padding: 3px 10px;
	border-radius: var(--border-radius-pill);
	font-weight: 600;
	background: var(--color-background-dark);
}

.wallet-offer__badge--claimed {
	background: var(--color-success);
	color: var(--color-primary-element-text);
}

.wallet-offer__link {
	font-weight: 600;
	text-decoration: underline;
}

.wallet-offer__hint {
	margin: 0;
}
</style>
