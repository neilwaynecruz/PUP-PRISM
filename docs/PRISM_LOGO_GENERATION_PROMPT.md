# PRISM Logo Generation Prompt

> **Archived design exploration.** Use the [current PRISM mark](../public/icon.svg) for all new work. Run `node resources/generate-icons.mjs` with Playwright Chromium installed to rebuild the icon set.

## Purpose
This file gives you a polished, cross-platform prompt you can paste into ChatGPT, Gemini, Midjourney-style tools, or any AI logo/icon generator to create a logo that fits **PRISM**.

PRISM is a system for:
- property and resource inventory
- stock receiving and issuance
- asset booking and handover
- operational monitoring and control

The system UI already leans toward:
- clean enterprise design
- modern blue-forward palette
- compact sidebar/app-icon usage
- both light and dark theme support

The prompt below is written to align with that identity.

---

## Best Prompt To Copy

```text
Design a premium, modern, professional logo for a web-based enterprise system named "PRISM".

About the system:
PRISM is a property, resource, and inventory management platform used for stock receiving, issuance, asset tracking, bookings, handovers, monitoring, and operational decision support. It is a serious institutional product, not a playful consumer app. The logo must communicate structure, trust, inventory control, precision, accountability, and smart operations.

Design objective:
Create a logo that feels clean, intelligent, credible, and memorable. It should look appropriate for a university or government-adjacent operational platform, while still feeling modern and digitally advanced. The result should be strong enough to serve as the core identity of the entire system.

Creative direction:
- Build the concept around the meaning of "PRISM" as clarity, organization, structure, intelligence, and multi-faceted visibility.
- Subtly reflect inventory, assets, logistics, tracking, boxed items, connected systems, or operational flow.
- The logo should feel geometric, balanced, and intentional.
- Prefer a symbol that can stand alone as an app icon or sidebar icon, plus a version that works with the wordmark "PRISM".

Visual style:
- sleek, minimal, enterprise-grade
- geometric but not cold
- modern and highly legible
- polished enough for SaaS, institutional software, and admin dashboards
- simple enough to scale down to favicon/app-icon size
- distinctive enough to avoid looking generic or templated

Color direction:
- prioritize a refined blue-centered palette that works beautifully in both light mode and dark mode
- use deep professional blues, cool slate tones, and optional subtle highlights
- avoid loud gradients unless they are very controlled and elegant
- ensure the mark remains recognizable in full color, monochrome, white-on-dark, and dark-on-light

Theme compatibility:
- must look excellent on a light background such as #F8FAFC or white
- must also look excellent on a dark background such as #0F172A or #111827
- avoid thin details that disappear in dark mode
- preserve contrast, readability, and shape recognition in both themes

Composition requirements:
- provide an icon mark that can fit inside a square app tile or sidebar button
- the icon should remain recognizable at small sizes
- the wordmark should feel aligned with the icon in spacing, weight, and proportion
- the overall silhouette should feel stable, sharp, and professional

Possible symbolic ideas to explore:
- a prism-inspired geometric form
- a structured cube or modular box system
- intersecting planes suggesting visibility and control
- a stylized monogram using P
- a mark suggesting tracking, organization, storage, movement, or assets
- subtle “multi-layer visibility” symbolism rather than literal rainbow prism imagery

Avoid:
- childish or playful style
- mascot logos
- cartoon aesthetics
- noisy gradients
- overly complex linework
- cliché academic seals or generic shields
- random rainbow prism effects
- trendy startup softness that weakens authority
- symbols that look like crypto, gaming, or fintech unless adapted for inventory operations

Output expectations:
- produce a polished logo concept with strong brand presentation
- show one primary logo and optionally a few refined concept directions
- include an icon-only version and a full logo version
- make it feel production-ready, premium, and system-appropriate
- center the design around clarity, inventory integrity, operational control, and trust

If text is included, use:
"PRISM"

Design this as if it will become the official identity of a real institutional inventory and asset operations platform.
```

---

## Why This Prompt Works

### 1. It defines what the system actually is
Many AI logo prompts fail because they only say “make a modern logo.” This prompt anchors the generator in the real product domain:
- inventory
- asset tracking
- operational workflows
- institutional credibility

That helps avoid random abstract logos with no connection to the system.

### 2. It gives the AI the correct tone
PRISM is not a gaming app, fashion brand, or crypto tool. The prompt explicitly pushes the model toward:
- trustworthy
- structured
- precise
- enterprise-ready

That matters because the logo has to feel aligned with dashboards, admin screens, and operations workflows.

### 3. It accounts for your real UI
Your system already uses:
- a compact app icon area
- blue-forward colors
- light and dark themes

The prompt tells the model to design for those exact constraints so the output is more likely to fit naturally into the app.

### 4. It avoids common bad outcomes
The “Avoid” section is important. Without it, many AI tools drift into:
- rainbow prism clichés
- soft startup logos
- over-decorated emblems
- generic shield logos

This prompt narrows the model toward something more useful and more professional.

---

## Recommended Use

### If the tool supports references or style settings
Add these preferences after the main prompt:

```text
Style preference: vector logo, clean negative space, crisp geometry, high contrast, premium brand identity presentation.
```

### If the tool asks for aspect ratio
Use one of these:
- `1:1` for icon exploration
- `4:3` or `3:2` for logo presentation boards

### If the tool allows multiple variations
Ask for:

```text
Generate 4 distinct directions, all based on the same brand brief:
1. Prism geometry
2. Inventory cube / modular system
3. Monogram P
4. Operational visibility / tracking concept
```

---

## Strong Follow-Up Prompt

If the first result is good but still not perfect, use this refinement prompt:

```text
Refine the chosen concept. Make it more iconic, more balanced, and more distinctive. Improve proportion, spacing, negative space, and small-size legibility. Keep the professional blue-centered enterprise look. Make sure it works equally well on light and dark backgrounds, and make the icon feel strong enough for a sidebar app tile, favicon, and dashboard header.
```

---

## Best Practical Advice

When you use the prompt, the best workflow is:

1. Generate 3 to 6 directions first.
2. Pick the strongest symbol, not just the prettiest presentation.
3. Ask the AI to refine that one direction.
4. Request:
   - icon-only
   - icon + wordmark
   - monochrome version
   - dark background preview
   - light background preview

That usually gives much better results than trying to get the final logo in a single generation.

