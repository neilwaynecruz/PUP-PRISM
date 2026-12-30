<script setup lang="ts">
import { useId } from 'vue';
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

const uid = useId();
const sealId = `prism-seal-${uid}`;
const goldId = `prism-gold-${uid}`;
</script>

<template>
    <svg
        viewBox="0 0 512 512"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        role="img"
        aria-label="PRISM emblem"
        :class="className"
        class="block shrink-0"
        v-bind="$attrs"
    >
        <defs>
            <linearGradient
                :id="sealId"
                x1="48"
                y1="32"
                x2="464"
                y2="480"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#7c1736" />
                <stop offset="55%" stop-color="#5e1028" />
                <stop offset="100%" stop-color="#42091b" />
            </linearGradient>
            <linearGradient
                :id="goldId"
                x1="262"
                y1="219"
                x2="343"
                y2="360"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#efd07d" />
                <stop offset="100%" stop-color="#c58f30" />
            </linearGradient>
        </defs>

        <!-- Sculpted PUP Oxblood Seal -->
        <rect
            x="16"
            y="16"
            width="480"
            height="480"
            rx="116"
            :fill="`url(#${sealId})`"
        />
        <rect
            x="32"
            y="32"
            width="448"
            height="448"
            rx="102"
            stroke="#e2be6b"
            stroke-opacity="0.32"
            stroke-width="4"
        />

        <!-- PUP Five-Pointed Gold Star at North Apex -->
        <polygon
            points="256,70 262.5,85.2 279,86.6 266.4,97.4 270.2,113.5 256,104.8 241.8,113.5 245.6,97.4 233,86.6 249.5,85.2"
            fill="#efd07d"
        />

        <!-- Segmented Isometric Hexagonal Custody Brackets -->
        <path
            d="M212 128L118 182V344L224 405"
            stroke="#f7f1e6"
            stroke-opacity="0.9"
            stroke-width="15"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <path
            d="M300 128L394 182V344L288 405"
            stroke="#e2be6b"
            stroke-opacity="0.92"
            stroke-width="15"
            stroke-linecap="round"
            stroke-linejoin="round"
        />

        <!-- Inner Isometric Optical Prism & Inventory Cube -->
        <!-- 1. Top Crown Facet (Supply & Verification) -->
        <polygon points="256,160 340,208 256,256 172,208" fill="#fbf6ec" />

        <!-- 2. Left Structural Ledger Facet (Property & Stock) -->
        <polygon points="165,220 249,268 249,365 165,317" fill="#eadecd" />
        <path
            d="M187 260L227 283M187 288L227 311"
            stroke="#5a0e25"
            stroke-opacity="0.42"
            stroke-width="10"
            stroke-linecap="round"
        />

        <!-- 3. Right Refracted Gold Facet (Resource & Foresight) -->
        <polygon
            points="263,268 347,220 347,317 263,365"
            :fill="`url(#${goldId})`"
        />
        <polygon
            points="263,268 347,220 305,292"
            fill="#fbf3dc"
            fill-opacity="0.34"
        />
    </svg>
</template>
