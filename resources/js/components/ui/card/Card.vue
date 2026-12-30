<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    data-slot="card"
    :class="
      cn(
        'bg-card text-card-foreground border-border flex min-w-0 flex-col gap-(--prism-card-space) rounded-xl border py-(--prism-card-space) shadow-card',
        props.class,
      )
    "
  >
    <slot />
  </div>
</template>
