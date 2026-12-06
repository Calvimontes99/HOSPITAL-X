<script setup lang="ts">
import { onMounted, ref } from 'vue'

const apiStatus = ref('Comprobando API...')
const apiError = ref('')
const apiBaseUrl = import.meta.env.VITE_API_BASE_URL ?? '/api'

onMounted(async () => {
  try {
    const response = await fetch(`${apiBaseUrl}/v1/health`)

    if (!response.ok) {
      throw new Error(`La API respondio con HTTP ${response.status}`)
    }

    const health = (await response.json()) as { status: string }
    apiStatus.value = health.status === 'ok' ? 'API conectada' : 'Respuesta inesperada'
  } catch (error) {
    apiError.value = error instanceof Error ? error.message : 'Error desconocido'
    apiStatus.value = 'API no disponible'
  }
})
</script>

<template>
  <main class="min-h-screen bg-slate-950 px-6 py-16 text-slate-100">
    <section class="mx-auto max-w-3xl rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-2xl">
      <p class="text-sm font-semibold uppercase tracking-[0.25em] text-cyan-400">HOSPITAL-X</p>
      <h1 class="mt-4 text-3xl font-bold tracking-tight sm:text-4xl">Infraestructura inicial</h1>
      <p class="mt-3 text-slate-300">Laravel, Vue, PostgreSQL y Redis preparados para desarrollo.</p>

      <div class="mt-8 rounded-xl bg-slate-800 p-5">
        <p class="font-medium">{{ apiStatus }}</p>
        <p v-if="apiError" class="mt-2 text-sm text-rose-300">{{ apiError }}</p>
        <p v-else class="mt-2 text-sm text-slate-400">Comprobacion de conectividad con Laravel.</p>
      </div>
    </section>
  </main>
</template>
