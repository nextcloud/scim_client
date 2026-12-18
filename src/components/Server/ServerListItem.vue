<!--
  - SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="server-list">
		<NcListItem
			:name="server.name"
			:forceDisplayActions="true">
			<template #subname>
				{{ server.url }}
			</template>
			<template #actions>
				<NcActionButton :closeAfterClick="true" @click="syncServer(server)">
					{{ t('scim_client', 'Sync') }}
					<template #icon>
						<SyncIcon :size="20" />
					</template>
				</NcActionButton>
				<NcActionButton :closeAfterClick="true" @click="showEditModal()">
					{{ t('scim_client', 'Edit') }}
					<template #icon>
						<PencilOutlineIcon :size="20" />
					</template>
				</NcActionButton>
				<NcActionButton :closeAfterClick="true" @click="showDeleteModal()">
					{{ t('scim_client', 'Delete') }}
					<template #icon>
						<NcLoadingIcon v-if="deleting" :size="20" />
						<TrashCanOutlineIcon v-else :size="20" />
					</template>
				</NcActionButton>
			</template>
		</NcListItem>
		<RegisterServerModal
			v-model:show="showEditDialog"
			:servers="servers"
			:getAllServers="getAllServers"
			:server="server" />
		<DeleteServerModal
			v-show="showDeleteDialog"
			v-model:show="showDeleteDialog"
			:server="server"
			:deleting="deleting"
			:deleteServer="deleteServer" />
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateUrl } from '@nextcloud/router'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcListItem from '@nextcloud/vue/components/NcListItem'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import SyncIcon from 'vue-material-design-icons/Sync.vue'
import TrashCanOutlineIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import DeleteServerModal from './DeleteServerModal.vue'
import RegisterServerModal from './RegisterServerModal.vue'
import logger from '../../logger.js'

export default {
	name: 'ServerListItem',
	components: {
		DeleteServerModal,
		NcActionButton,
		NcListItem,
		NcLoadingIcon,
		PencilOutlineIcon,
		RegisterServerModal,
		SyncIcon,
		TrashCanOutlineIcon,
	},

	props: {
		server: {
			type: Object,
			required: true,
		},

		servers: {
			type: Array,
			required: true,
		},

		getAllServers: {
			type: Function,
			required: true,
		},
	},

	data() {
		return {
			deleting: false,
			showDeleteDialog: false,
			showEditDialog: false,
			syncing: false,
		}
	},

	methods: {
		syncServer(server) {
			this.syncing = true

			axios.post(generateUrl(`apps/scim_client/servers/${server.id}/sync`))
				.then((res) => {
					if (res.data.success) {
						showSuccess(t('scim_client', 'Sync request successful. This may take a while'))
					} else {
						showError(t('scim_client', 'Sync request failed. Check the logs'))
					}
				})
				.catch((err) => {
					logger.debug(err)
					showError(t('scim_client', 'Sync request failed. Check the logs'))
				})
				.finally(() => {
					this.syncing = false
				})
		},

		deleteServer(server) {
			this.deleting = true

			confirmPassword().then(() => {
				axios.delete(generateUrl(`apps/scim_client/servers/${server.id}`))
					.then((res) => {
						if (res.data.success) {
							showSuccess(t('scim_client', 'Server successfully deleted'))
							this.getAllServers()
						} else {
							showError(t('scim_client', 'Failed to delete server. Check the logs'))
						}
					})
					.catch((err) => {
						logger.debug(err)
						showError(t('scim_client', 'Failed to delete server. Check the logs'))
					})
					.finally(() => {
						this.deleting = false
						this.showDeleteDialog = false
					})
			}).catch(() => {
				this.deleting = false
				this.showDeleteDialog = false
				showError(t('scim_client', 'Password confirmation failed'))
			})
		},

		showEditModal() {
			this.showEditDialog = true
		},

		showDeleteModal() {
			this.showDeleteDialog = true
		},
	},
}
</script>
