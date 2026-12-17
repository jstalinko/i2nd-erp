import type { ApiResponse } from '~/types/api'
import type { Branch } from '~/types/branch'

export const useBranches = () => {
  const api = useApi()

  const fetchBranches = (params: { q?: string; city?: string } = {}) => {
    const cleanParams = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== ''),
    )
    return api<ApiResponse<Branch[]>>('/branches', { query: cleanParams })
  }

  const fetchBranchDetail = (slug: string) => {
    return api<ApiResponse<Branch>>(`/branches/${encodeURIComponent(slug)}`)
  }

  return {
    fetchBranches,
    fetchBranchDetail,
  }
}
