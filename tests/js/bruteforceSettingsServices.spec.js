/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { describe, expect, test, vi } from 'vitest'
import { addWhitelist, deleteWhitelist, resetAttempts } from '../../src/services/bruteforceSettingsServices.js'

vi.mock('@nextcloud/axios', () => ({
	default: {
		post: vi.fn(),
		delete: vi.fn(),
	},
}))
vi.mock('@nextcloud/password-confirmation', () => ({
	addPasswordConfirmationInterceptors: (client) => { client.confirmsPassword = true },
	PwdConfirmationMode: { Strict: 'strict' },
}))

// The server refuses these requests unless they carry the password
describe('bruteforceSettingsServices', () => {
	const strict = expect.objectContaining({ confirmPassword: 'strict' })

	test('adds the password confirmation to the requests', () => {
		expect(axios.confirmsPassword).toBe(true)
	})

	test('confirms the password when adding an entry', async () => {
		const item = { ip: '10.0.0.0', mask: 8 }
		await addWhitelist(item)
		expect(axios.post).toHaveBeenLastCalledWith(expect.any(String), item, strict)
	})

	test('confirms the password when deleting an entry', async () => {
		await deleteWhitelist(1)
		expect(axios.delete).toHaveBeenLastCalledWith(expect.stringContaining('ipwhitelist/1'), strict)
	})

	test('confirms the password when resetting attempts', async () => {
		axios.delete.mockResolvedValue({ data: { ocs: { data: {} } } })
		await resetAttempts('192.0.2.1')
		expect(axios.delete).toHaveBeenLastCalledWith(expect.stringContaining('attempts'), expect.objectContaining({ params: { ip: '192.0.2.1' }, confirmPassword: 'strict' }))
	})
})
