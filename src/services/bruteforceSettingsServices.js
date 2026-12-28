/*!
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { addPasswordConfirmationInterceptors, PwdConfirmationMode } from '@nextcloud/password-confirmation'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'

import '@nextcloud/password-confirmation/style.css'

// Not withStrictPasswordConfirmation(): it asks /login/confirm first, which fails if the admin's own address is blocked
addPasswordConfirmationInterceptors(axios)
const strict = { confirmPassword: PwdConfirmationMode.Strict }

/**
 * Get the current IP whitelist
 */
export async function getWhitelist() {
	return axios.get(generateUrl('apps/bruteforcesettings/ipwhitelist'))
}

/**
 * Add a new IP to the whitelist
 *
 * @param {object} item Item to add
 * @param {string} item.ip IP to add
 * @param {number} item.mask Mask to add
 * @param {string} item.comment Comment
 */
export async function addWhitelist(item) {
	return axios.post(
		generateUrl('apps/bruteforcesettings/ipwhitelist'),
		item,
		strict,
	)
}

/**
 * Delete an IP from the whitelist
 *
 * @param {string} id ID of the IP to delete
 */
export async function deleteWhitelist(id) {
	return axios.delete(generateUrl(`apps/bruteforcesettings/ipwhitelist/${id}`), strict)
}

/**
 * Get the brute-force protection status of an IP address
 *
 * @param {string} ip IP address
 */
export async function getAttempts(ip) {
	const response = await axios.get(generateOcsUrl('apps/bruteforcesettings/api/v1/attempts'), { params: { ip } })
	return response.data.ocs.data
}

/**
 * Reset the failed attempts of an IP address and get its new status
 *
 * @param {string} ip IP address
 */
export async function resetAttempts(ip) {
	const response = await axios.delete(generateOcsUrl('apps/bruteforcesettings/api/v1/attempts'), { params: { ip }, ...strict })
	return response.data.ocs.data
}
