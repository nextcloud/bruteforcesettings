/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showSuccess } from '@nextcloud/dialogs/toast'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, test, vi } from 'vitest'
import AttemptsDialog from '../../src/components/AttemptsDialog.vue'
import AttemptsItem from '../../src/components/AttemptsItem.vue'
import { getAttempts, resetAttempts } from '../../src/services/bruteforceSettingsServices.js'

vi.mock('../../src/services/bruteforceSettingsServices.js', () => ({
	getAttempts: vi.fn(),
	resetAttempts: vi.fn(),
}))
vi.mock('@nextcloud/dialogs/toast', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

const blocked = {
	ip: '192.0.2.1',
	protectionEnabled: true,
	bypassListed: false,
	attempts: 11,
	limitReached: true,
	blockedActions: ['login'],
}
const unblocked = { ...blocked, attempts: 0, limitReached: false, blockedActions: [] }

/**
 * Open the dialog and check an address
 *
 * @param {string} ip IP address
 */
async function check(ip) {
	const wrapper = mount(AttemptsDialog, {
		global: {
			stubs: { NcDialog: { template: '<div><slot /></div>' } },
		},
	})
	await wrapper.find('input[name="attempts-ip"]').setValue(ip)
	await wrapper.find('form').trigger('submit')
	await flushPromises()
	return wrapper
}

describe('AttemptsDialog', () => {
	afterEach(() => {
		vi.clearAllMocks()
	})

	test('shows a blocked address and unblocks it', async () => {
		getAttempts.mockResolvedValue(blocked)
		resetAttempts.mockResolvedValue(unblocked)

		const wrapper = await check(' 192.0.2.1 ')
		expect(getAttempts).toHaveBeenCalledWith('192.0.2.1')
		const item = wrapper.findComponent(AttemptsItem)
		expect(item.text()).toContain('currently blocked for')
		expect(item.text()).toContain('Login')

		await item.find('button').trigger('click')
		await flushPromises()
		expect(resetAttempts).toHaveBeenCalledWith('192.0.2.1')
		expect(showSuccess).toHaveBeenCalledWith('The failed attempts of 192.0.2.1 were reset.')
		expect(item.text()).toContain('not currently blocked')
		expect(item.find('button').exists()).toBe(false)
	})

	test('keeps the status if unblocking fails', async () => {
		getAttempts.mockResolvedValue(blocked)
		resetAttempts.mockRejectedValue(new Error())

		const wrapper = await check('192.0.2.1')
		await wrapper.findComponent(AttemptsItem).find('button').trigger('click')
		await flushPromises()
		expect(showError).toHaveBeenCalled()
		expect(showSuccess).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('currently blocked for')
	})

	test('explains an invalid address', async () => {
		getAttempts.mockRejectedValue({ response: { status: 400 } })

		const wrapper = await check('foo')
		expect(wrapper.text()).toContain('Enter a single valid IPv4 or IPv6 address.')
		expect(wrapper.findComponent(AttemptsItem).exists()).toBe(false)
	})

	test('warns if the limit is reached by an unknown action', () => {
		const wrapper = mount(AttemptsItem, { props: { status: { ...blocked, blockedActions: [] } } })
		expect(wrapper.text()).toContain('may be blocked')
		expect(wrapper.find('button').text()).toBe('Unblock')
	})

	test('offers no reset if the protection is disabled', () => {
		const wrapper = mount(AttemptsItem, { props: { status: { ...unblocked, attempts: 3, protectionEnabled: false } } })
		expect(wrapper.find('button').exists()).toBe(false)
	})

	test.each([
		[['login'], 'currently blocked for'],
		[[], 'may be blocked'],
	])('explains why an address cannot be unblocked if the protection is disabled (blocked actions: %j)', (blockedActions, text) => {
		const wrapper = mount(AttemptsItem, { props: { status: { ...blocked, blockedActions, protectionEnabled: false } } })
		expect(wrapper.text()).toContain(text)
		expect(wrapper.text()).toContain('cannot be unblocked')
		expect(wrapper.find('button').exists()).toBe(false)
	})
})
