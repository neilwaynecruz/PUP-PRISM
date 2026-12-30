import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

export const buttonVariants = cva(
  "inline-flex cursor-pointer touch-manipulation items-center justify-center gap-2 whitespace-nowrap rounded-lg text-sm font-medium transition-[color,background-color,border-color,box-shadow,opacity,transform] duration-150 ease-out active:scale-[0.99] motion-reduce:active:scale-100 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-[2px] focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "border border-primary bg-primary text-primary-foreground shadow-[var(--prism-shadow-primary-btn)] hover:border-primary-deep hover:bg-primary-deep dark:border-[#9e2b4b] dark:bg-[#821b38] dark:text-[#faf7f2] dark:hover:border-[#b03457] dark:hover:bg-[#952142]",
        destructive:
          "border border-destructive bg-destructive text-destructive-foreground shadow-2xs hover:bg-destructive/90 focus-visible:ring-destructive/30",
        outline:
          "border border-border bg-card text-foreground shadow-2xs hover:border-foreground/25 hover:bg-muted/65 dark:bg-surface-elevated/80 dark:border-input dark:hover:border-foreground/30 dark:hover:bg-surface-elevated",
        secondary:
          "border border-transparent bg-secondary text-secondary-foreground hover:bg-secondary/80",
        ghost:
          "hover:bg-muted/75 hover:text-foreground dark:hover:bg-muted/60",
        link: "text-primary underline-offset-4 hover:underline active:scale-100",
      },
      size: {
        "default": "h-9 min-h-11 px-4 py-2 has-[>svg]:px-3.5 sm:min-h-9",
        "sm": "h-8 min-h-11 rounded-lg gap-1.5 px-3.5 has-[>svg]:px-3 sm:min-h-8",
        "lg": "h-11 min-h-11 rounded-lg px-6 has-[>svg]:px-5",
        "icon": "size-11 sm:size-9",
        "icon-sm": "size-11 sm:size-8",
        "icon-lg": "size-11 sm:size-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
