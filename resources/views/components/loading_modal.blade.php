@props([
    'id' => 'loading-modal',
    'text' => 'Loading...',
])

<style>
    @keyframes radial-spin {
        0% {
            transform: rotate(0deg);
        }
        100% {
            transform: rotate(360deg);
        }
    }

    @keyframes radial-pulse {
        0%, 100% {
            opacity: 0.4;
        }
        50% {
            opacity: 1;
        }
    }

    .loading-radial {
        width: 56px;
        height: 56px;
        border-radius: 50%;
        position: relative;
        animation: radial-spin 1.2s linear infinite;
    }

    .loading-logo-wrap {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 2rem;
        height: 2rem;
    }

    .loading-logo {
        width: 100%;
        height: 100%;
        border-radius: 50%;
        object-fit: contain;
    }

    .loading-radial::before {
        content: '';
        position: absolute;
        inset: 0;
        border-radius: 50%;
        border: 4px solid transparent;
        border-top-color: #635BFF;
        border-right-color: #635BFF;
    }

    .loading-radial::after {
        content: '';
        position: absolute;
        inset: 6px;
        border-radius: 50%;
        border: 4px solid transparent;
        border-bottom-color: #a5a3ff;
        border-left-color: #a5a3ff;
        animation: radial-spin 0.8s linear infinite reverse;
    }

    .loading-text {
        animation: radial-pulse 1.5s ease-in-out infinite;
    }
</style>

<div
    id="{{ $id }}"
    data-modal
    data-modal-static
    class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50"
>
    <div class="flex flex-col items-center justify-center">

        {{-- Radial Spinner --}}
        <div class="relative mb-5">
            <div class="loading-radial"></div>

            <div class="loading-logo-wrap">
                <img
                    src="{{ asset('assets/images/biringan-mark.webp') }}"
                    alt="Logo"
                    class="loading-logo"
                />
            </div>
        </div>

        {{-- Changeable Text --}}
        <p class="loading-text text-sm font-medium text-white text-center">
            {{ $text }}
        </p>

    </div>
</div>
