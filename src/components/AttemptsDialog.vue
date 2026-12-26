<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:name="t('bruteforcesettings', 'Check or unblock an IP address')"
		size="normal"
		@closing="$emit('close')">
		<form class="attempts-dialog__form" @submit.prevent="check">
			<NcTextField
				v-model.trim="ip"
				name="attempts-ip"
				:label="t('bruteforcesettings', 'IP address')"
				:error="!!errorText"
				:helper-text="errorText" />
			<NcButton class="attempts-dialog__submit" type="submit" :disabled="!ip || loading">
				{{ t('bruteforcesettings', 'Check') }}
			</NcButton>
		</form>
		<div class="attempts-dialog__result" aria-live="polite">
			<AttemptsItem
				v-if="status"
				:status="status"
				:loading="loading"
				@reset="reset" />
		</div>
	</NcDialog>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs/toast'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AttemptsItem from './AttemptsItem.vue'
import { getAttempts, resetAttempts } from '../services/bruteforceSettingsServices.js'

export default {
	name: 'AttemptsDialog',
	components: {
		AttemptsItem,
		NcButton,
		NcDialog,
		NcTextField,
	},

	emits: ['close'],

	data() {
		return {
			ip: '',
			status: null,
			loading: false,
			errorText: '',
		}
	},

	methods: {
		t,
		async check() {
			this.loading = true
			this.status = null
			this.errorText = ''
			try {
				this.status = await getAttempts(this.ip)
			} catch (error) {
				this.errorText = error.response?.status === 400
					? t('bruteforcesettings', 'Enter a single valid IPv4 or IPv6 address.')
					: t('bruteforcesettings', 'Failed to check the IP address.')
			} finally {
				this.loading = false
			}
		},

		async reset() {
			this.loading = true
			try {
				this.status = await resetAttempts(this.status.ip)
				showSuccess(t('bruteforcesettings', 'The failed attempts of {ip} were reset.', { ip: this.status.ip }))
			} catch {
				showError(t('bruteforcesettings', 'Failed to reset the failed attempts.'))
			} finally {
				this.loading = false
			}
		},
	},
}
</script>

<style lang="scss" scoped>
.attempts-dialog__form {
	display: flex;
	align-items: flex-start;
	gap: calc(var(--default-grid-baseline) * 2);
}

.attempts-dialog__submit {
	flex-shrink: 0;
	margin-block-start: 6px; // to align with the input, which leaves space for its label
}

.attempts-dialog__result {
	padding-block-end: calc(var(--default-grid-baseline) * 3);
}
</style>
