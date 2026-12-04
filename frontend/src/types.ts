export interface UserRef {
  id: number
  email: string
  name: string
  isActive: boolean
}

export interface Me extends UserRef {
  isAdmin: boolean
}

export interface AdminUser extends UserRef {
  isAdmin: boolean
  createdAt: string
}

export interface Environment {
  id: number
  name: string
  sortOrder: number
  isActive: boolean
}

export interface Application {
  id: number
  name: string
  description: string | null
  url: string | null
  isActive: boolean
  /** Empty means the application exists in every environment. */
  environmentIds: number[]
}

export type Status = 'pending' | 'approved' | 'rejected' | 'closed' | 'cancelled' | 'expired'

export interface RequestEvent {
  id: number
  action: string
  actor: UserRef | null
  note: string | null
  createdAt: string
}

export interface RequestComment {
  id: number
  author: UserRef
  body: string
  createdAt: string
}

export interface AccessRequest {
  id: number
  environment: { id: number; name: string }
  application: { id: number; name: string; url: string | null }
  requester: UserRef
  approver: UserRef
  description: string
  endDate: string
  status: Status
  overdue: boolean
  decisionNote: string | null
  decidedAt: string | null
  decidedBy: UserRef | null
  closeNote: string | null
  closedAt: string | null
  closedBy: UserRef | null
  reminderCount: number
  lastReminderAt: string | null
  createdAt: string
  deletedAt: string | null
  deletedBy: UserRef | null
  can: { approve: boolean; reject: boolean; close: boolean; cancel: boolean; delete: boolean; comment: boolean; edit: boolean }
  events?: RequestEvent[]
  comments?: RequestComment[]
}

export interface CatalogEnvironment extends Environment {
  applications: (Application & { approver: { id: number; name: string } })[]
}
