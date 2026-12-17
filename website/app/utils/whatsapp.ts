export function normalizeWhatsappNumber(phone: string | null | undefined): string | null {
  if (!phone) return null
  const digits = phone.replace(/\D+/g, '')
  if (!digits) return null
  if (digits.startsWith('0')) return `62${digits.slice(1)}`
  if (digits.startsWith('8')) return `62${digits}`
  return digits
}

export function buildBranchProductWhatsappUrl(params: {
  whatsapp: string | null | undefined
  branchName: string
  productName: string
  variantName?: string | null
  productUrl?: string | null
}): string | null {
  const number = normalizeWhatsappNumber(params.whatsapp)
  if (!number) return null

  const productLine = params.variantName
    ? `${params.productName} (${params.variantName})`
    : params.productName

  const lines = [
    `Halo Admin ${params.branchName}.`,
    '',
    'Saya tertarik dengan produk:',
    '',
    productLine,
    '',
    'Apakah produk tersebut masih tersedia?',
    'Mohon informasi harga dan detail produk.',
  ]

  if (params.productUrl) {
    lines.push('', `Link produk: ${params.productUrl}`)
  }

  lines.push('', 'Terima kasih.')

  return `https://wa.me/${number}?text=${encodeURIComponent(lines.join('\n'))}`
}

export function buildBranchGeneralWhatsappUrl(params: {
  whatsapp: string | null | undefined
  branchName: string
}): string | null {
  const number = normalizeWhatsappNumber(params.whatsapp)
  if (!number) return null

  const message = [
    `Halo Admin ${params.branchName}.`,
    '',
    'Saya ingin bertanya mengenai ketersediaan produk di cabang ini.',
    '',
    'Terima kasih.',
  ].join('\n')

  return `https://wa.me/${number}?text=${encodeURIComponent(message)}`
}

export function formatIndonesianTimestamp(iso: string | null | undefined): string {
  if (!iso) return ''
  try {
    const date = new Date(iso)
    return new Intl.DateTimeFormat('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      timeZoneName: 'short',
    }).format(date)
  } catch {
    return iso
  }
}
