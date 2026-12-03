import { defineStore } from 'pinia'
import { get, post } from '../api'
import type { Me } from '../types'

export const useAuth = defineStore('auth', {
  state: () => ({ user: null as Me | null, loaded: false }),
  getters: {
    isAdmin: (s) => s.user?.isAdmin ?? false,
  },
  actions: {
    async load() {
      if (this.loaded) return
      try {
        this.user = (await get<{ user: Me | null }>('/api/auth/me')).user
      } finally {
        this.loaded = true
      }
    },
    async requestCode(email: string) {
      return post<{ message: string }>('/api/auth/request-otp', { email })
    },
    async verify(email: string, code: string) {
      this.user = (await post<{ user: Me }>('/api/auth/verify-otp', { email, code })).user
    },
    async logout() {
      try {
        await post('/api/auth/logout')
      } finally {
        this.user = null
      }
    },
  },
})
