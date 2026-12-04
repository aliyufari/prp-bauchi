import { useToast } from '@/composables/useToast'
import { ref } from 'vue'

/** True while any file is being prepared (buttons can show a spinner with it). */
export const downloading = ref(false)

/**
 * Downloads an export (Excel, CSV, report) without leaving the page: the user sees
 * "Preparing…", and a failure shows a message instead of a tab that never stops loading.
 */
export async function downloadFile(url: string, fallbackName = 'export.xlsx'): Promise<void> {
  const toast = useToast()
  if (downloading.value) return
  downloading.value = true
  toast.info('Preparing your file…')
  try {
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/octet-stream' } })
    if (!res.ok) {
      throw new Error(res.status === 403 ? 'You are not allowed to download this.' : res.status === 419 ? 'Your session expired. Refresh the page and try again.' : `The server answered ${res.status}.`)
    }
    const disposition = res.headers.get('content-disposition') ?? ''
    const match = /filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i.exec(disposition)
    const name = decodeURIComponent(match?.[1] ?? match?.[2] ?? fallbackName)
    const href = URL.createObjectURL(await res.blob())
    const a = document.createElement('a')
    a.href = href
    a.download = name
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(href), 2000)
    toast.success('Download ready.')
  } catch (e) {
    toast.error(`Download failed. ${(e as Error).message}`)
  } finally {
    downloading.value = false
  }
}
