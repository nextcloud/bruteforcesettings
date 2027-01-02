<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<NcNoteCard :type="level" :heading="status.ip">
			<p>{{ statusText }}</p>
			<ul v-if="isBlocked" class="attempts-item__actions">
				<li v-for="action in status.blockedActions" :key="action">
					{{ actionLabels[action] ?? action }}
				</li>
			</ul>
			<p v-if="status.limitReached && !status.protectionEnabled">
				{{ t('bruteforcesettings', 'Brute-force protection is disabled on this server, so this address cannot be unblocked. Any block ends on its own within 30 minutes.') }}
			</p>
			<p v-if="status.attempts">
				{{ n('bruteforcesettings', '%n failed attempt in the last 12 hours.', '%n failed attempts in the last 12 hours.', status.attempts) }}
			</p>
			<p v-if="isIPv6">
				{{ t('bruteforcesettings', 'IPv6 addresses are blocked and unblocked for their whole subnet.') }}
			</p>
		</NcNoteCard>
		<NcButton
			v-if="canReset"
			variant="primary"
			:disabled="loading"
			@click="$emit('reset')">
			{{ status.limitReached ? t('bruteforcesettings', 'Unblock') : t('bruteforcesettings', 'Reset failed attempts') }}
		</NcButton>
	</div>
</template>

<script>
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'

export default {
	name: 'AttemptsItem',
	components: {
		NcButton,
		NcNoteCard,
	},

	props: {
		status: {
			type: Object,
			required: true,
		},

		loading: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['reset'],

	data() {
		return {
			actionLabels: {
				login: t('bruteforcesettings', 'Login'),
				sudo: t('bruteforcesettings', 'Password confirmation'),
				solveChallenge: t('bruteforcesettings', 'Two-factor authentication'),
				passwordResetEmail: t('bruteforcesettings', 'Password reset'),
				publicLinkAuth: t('bruteforcesettings', 'Password of a public share'),
				public_dav_auth: t('bruteforcesettings', 'Access to a public share via WebDAV'),
			},
		}
	},

	computed: {
		isBlocked() {
			return this.status.blockedActions.length > 0
		},

		isIPv6() {
			return this.status.ip.includes(':') && !this.status.ip.includes('.')
		},

		canReset() {
			return this.status.attempts > 0 && this.status.protectionEnabled
		},

		level() {
			if (this.isBlocked) {
				return 'error'
			}
			return this.status.protectionEnabled && !this.status.bypassListed && !this.status.limitReached ? 'success' : 'warning'
		},

		statusText() {
			if (this.isBlocked) {
				return t('bruteforcesettings', 'This address is currently blocked for:')
			}
			if (this.status.limitReached) {
				return t('bruteforcesettings', 'This address has many recent failed attempts and may be blocked for some actions.')
			}
			if (!this.status.protectionEnabled) {
				return t('bruteforcesettings', 'Brute-force protection is disabled on this server.')
			}
			if (this.status.bypassListed) {
				return t('bruteforcesettings', 'This address bypasses brute-force protection.')
			}
			return t('bruteforcesettings', 'This address is not currently blocked.')
		},
	},

	methods: {
		n,
		t,
	},
}
</script>

<style lang="scss" scoped>
.attempts-item__actions {
	list-style: disc;
	padding-inline-start: calc(var(--default-grid-baseline) * 5);
}
</style>
