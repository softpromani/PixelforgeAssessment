import type { LucideIcon } from 'lucide-vue-next';

export interface User {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export interface WalletSummary {
    balance_nanodollars: number;
    reserved_nanodollars: number;
    available_nanodollars: number;
    balance_usd: string;
    reserved_usd: string;
    available_usd: string;
    balance_display: string;
    available_display: string;
}

export interface Auth {
    user: User;
    wallet: WalletSummary | null;
}

export interface FlashMessages {
    success: string | null;
    error: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: FlashMessages;
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export type GenerationSize = '1024x1024' | '1536x1024' | '1024x1536';
export type GenerationQuality = 'low' | 'medium' | 'high';
export type GenerationStatus = 'queued' | 'processing' | 'succeeded' | 'failed';

export interface PricingConfig {
    object: string;
    currency: string;
    unit: string;
    rates: {
        input_text_tokens: string;
        input_image_tokens: string;
        output_tokens: string;
        reasoning_tokens: string;
    };
    tokens: {
        characters_per_text_token: number;
        text_token_variance: number;
        per_reference_image: number;
        output: Record<GenerationQuality, Record<GenerationSize, number>>;
        reasoning: Record<GenerationQuality, { min: number; max: number }>;
    };
}

export interface GenerationItem {
    id: number;
    uuid: string;
    pixelforge_id: string | null;
    prompt: string;
    size: GenerationSize;
    quality: GenerationQuality;
    reference_images: string[];
    status: GenerationStatus;
    raw_status: string;
    is_terminal: boolean;
    rates_snapshot: Record<string, string>;
    estimated_provider_cost_usd: string;
    estimated_user_cost_usd: string;
    estimated_user_cost_display: string;
    min_user_cost_display: string;
    max_user_cost_display: string;
    reserved_user_cost_display: string;
    actual_provider_cost_usd: string | null;
    actual_user_cost_usd: string | null;
    actual_user_cost_display: string | null;
    usage: {
        input_text_tokens: number;
        input_image_tokens: number;
        output_tokens: number;
        reasoning_tokens: number;
        total_tokens: number;
    } | null;
    image_url: string | null;
    image_url_expires_at: string | null;
    image_expired: boolean;
    error_code: string | null;
    error_message: string | null;
    created_at: string | null;
    provider_started_at: string | null;
    provider_completed_at: string | null;
}

export interface CreditTransactionItem {
    id: number;
    type: 'top_up' | 'generation_charge' | 'admin_adjustment';
    generation_id: number | null;
    amount_nanodollars: number;
    amount_usd: string;
    amount_display: string;
    balance_after_display: string;
    balance_after_usd: string;
    description: string;
    created_at: string | null;
}

export type BreadcrumbItemType = BreadcrumbItem;
