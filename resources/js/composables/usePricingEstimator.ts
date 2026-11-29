import type { GenerationQuality, GenerationSize, PricingConfig } from '@/types';

const NANODOLLARS_PER_DOLLAR = 1_000_000_000;

export function usdToNanodollars(amount: string): number {
    const match = amount.trim().match(/^(-)?(\d+)(?:\.(\d+))?$/);
    if (!match) {
        return 0;
    }
    const negative = match[1] === '-';
    const whole = Number(match[2]);
    const fraction = (match[3] ?? '').slice(0, 9).padEnd(9, '0');
    const nano = whole * NANODOLLARS_PER_DOLLAR + Number(fraction);
    return negative ? -nano : nano;
}

export function ratePer1MToNanodollarsPerToken(ratePer1M: string): number {
    return Math.trunc(usdToNanodollars(ratePer1M) / 1_000_000);
}

export function applyMarkup(providerNanodollars: number, markupPercent = 25): number {
    if (providerNanodollars <= 0) {
        return 0;
    }
    return Math.trunc((providerNanodollars * (100 + markupPercent) + 50) / 100);
}

export function toExactUsd(nanodollars: number): string {
    const sign = nanodollars < 0 ? '-' : '';
    const abs = Math.abs(Math.trunc(nanodollars));
    const whole = Math.trunc(abs / NANODOLLARS_PER_DOLLAR);
    const frac = String(abs % NANODOLLARS_PER_DOLLAR).padStart(9, '0');
    return `${sign}${whole}.${frac}`;
}

export function toDisplayUsd(nanodollars: number, minDecimals = 2): string {
    const sign = nanodollars < 0 ? '-$' : '$';
    const [whole, frac] = toExactUsd(Math.abs(nanodollars)).split('.');
    let trimmed = frac.replace(/0+$/, '');
    if (trimmed.length < minDecimals) {
        trimmed = trimmed.padEnd(minDecimals, '0');
    }
    return `${sign}${Number(whole).toLocaleString('en-US')}.${trimmed}`;
}

export interface EstimateBreakdown {
    characters: number;
    inputTextMin: number;
    inputTextEstimated: number;
    inputTextMax: number;
    inputImage: number;
    output: number;
    reasoningMin: number;
    reasoningEstimated: number;
    reasoningMax: number;
    providerMinNano: number;
    providerEstimatedNano: number;
    providerMaxNano: number;
    userMinNano: number;
    userEstimatedNano: number;
    userMaxNano: number;
    markupPercent: number;
}

export function estimateGenerationCost(
    prompt: string,
    size: GenerationSize,
    quality: GenerationQuality,
    referenceImageCount: number,
    pricing: PricingConfig,
    markupPercent = 25,
): EstimateBreakdown {
    const charsPerToken = Math.max(1, pricing.tokens.characters_per_text_token || 4);
    const variance = pricing.tokens.text_token_variance ?? 0.15;
    const perRefImage = pricing.tokens.per_reference_image ?? 765;

    // Count Unicode code points (matches PHP mb_strlen(..., 'UTF-8')).
    const characters = [...prompt.trim()].length;
    const inputTextEstimated = Math.ceil(characters / charsPerToken);
    const inputTextMin = Math.floor(inputTextEstimated * (1 - variance));
    const inputTextMax = Math.ceil(inputTextEstimated * (1 + variance));

    const inputImage = Math.max(0, referenceImageCount) * perRefImage;
    const output = pricing.tokens.output?.[quality]?.[size] ?? 0;

    const reasoningMin = pricing.tokens.reasoning?.[quality]?.min ?? 0;
    const reasoningMax = pricing.tokens.reasoning?.[quality]?.max ?? 0;
    const reasoningEstimated = Math.trunc((reasoningMin + reasoningMax) / 2);

    const textRate = ratePer1MToNanodollarsPerToken(pricing.rates.input_text_tokens);
    const imgRate = ratePer1MToNanodollarsPerToken(pricing.rates.input_image_tokens);
    const outRate = ratePer1MToNanodollarsPerToken(pricing.rates.output_tokens);
    const reasonRate = ratePer1MToNanodollarsPerToken(pricing.rates.reasoning_tokens);

    const providerMinNano = inputTextMin * textRate + inputImage * imgRate + output * outRate + reasoningMin * reasonRate;
    const providerEstimatedNano =
        inputTextEstimated * textRate + inputImage * imgRate + output * outRate + reasoningEstimated * reasonRate;
    const providerMaxNano = inputTextMax * textRate + inputImage * imgRate + output * outRate + reasoningMax * reasonRate;

    return {
        characters,
        inputTextMin,
        inputTextEstimated,
        inputTextMax,
        inputImage,
        output,
        reasoningMin,
        reasoningEstimated,
        reasoningMax,
        providerMinNano,
        providerEstimatedNano,
        providerMaxNano,
        userMinNano: applyMarkup(providerMinNano, markupPercent),
        userEstimatedNano: applyMarkup(providerEstimatedNano, markupPercent),
        userMaxNano: applyMarkup(providerMaxNano, markupPercent),
        markupPercent,
    };
}
