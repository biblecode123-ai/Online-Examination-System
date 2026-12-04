@extends('layouts.app')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card shadow-sm border-0 rounded-lg">
                <div class="card-header bg-primary text-white p-4">
                    <h3 class="mb-0 flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-2"><path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z"/><path d="M5 3v4"/><path d="M19 17v4"/><path d="M3 5h4"/><path d="M17 19h4"/></svg>
                        AI Blog Content Enhancer
                    </h3>
                    <p class="mb-0 opacity-75">Improve your blog's quality, SEO, and readability using Gemini & OpenAI</p>
                </div>
                <div class="card-body p-4">
                    <div class="row">
                        <div class="col-md-12 mb-4">
                            <label for="blog-content" class="form-label font-weight-bold">Blog Content</label>
                            <textarea id="blog-content" class="form-control" rows="10" placeholder="Paste your blog content here..."></textarea>
                            <div class="mt-3 d-flex align-items-center gap-3">
                                <select id="enhancement-mode" class="form-select w-auto">
                                    <option value="general">General Enhancement</option>
                                    <option value="seo">SEO Optimization</option>
                                    <option value="professional">Professional Tone</option>
                                    <option value="shorter">Make it Shorter</option>
                                </select>
                                <button id="enhance-btn" class="btn btn-primary px-4 py-2 font-weight-bold transition-all">
                                    <span id="btn-text">🚀 Enhance with AI</span>
                                    <span id="btn-loader" class="spinner-border spinner-border-sm d-none" role="status"></span>
                                </button>
                            </div>
                            <div id="error-alert" class="alert alert-danger mt-3 d-none"></div>
                        </div>
                    </div>

                    <div id="preview-section" class="row d-none">
                        <hr class="my-4">
                        <div class="col-md-6">
                            <h5 class="text-secondary font-weight-bold mb-3">Original</h5>
                            <div id="original-preview" class="p-3 bg-light border rounded" style="white-space: pre-wrap; min-height: 200px;"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="text-success font-weight-bold mb-0">AI Enhanced</h5>
                                <button id="copy-btn" class="btn btn-sm btn-outline-success">📋 Copy Content</button>
                            </div>
                            <div id="enhanced-preview" class="p-3 bg-white border border-success rounded stats-card" style="white-space: pre-wrap; min-height: 200px;"></div>
                            <div class="mt-2 text-right">
                                <small id="provider-badge" class="badge badge-info"></small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .transition-all { transition: all 0.3s ease; }
    .stats-card { box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
    #enhance-btn:disabled { cursor: not-allowed; opacity: 0.7; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const enhanceBtn = document.getElementById('enhance-btn');
    const btnText = document.getElementById('btn-text');
    const btnLoader = document.getElementById('btn-loader');
    const blogTextArea = document.getElementById('blog-content');
    const modeSelect = document.getElementById('enhancement-mode');
    const errorAlert = document.getElementById('error-alert');
    const previewSection = document.getElementById('preview-section');
    const originalPreview = document.getElementById('original-preview');
    const enhancedPreview = document.getElementById('enhanced-preview');
    const copyBtn = document.getElementById('copy-btn');
    const providerBadge = document.getElementById('provider-badge');

    enhanceBtn.addEventListener('click', async function() {
        const content = blogTextArea.value.trim();
        const mode = modeSelect.value;

        if (!content) {
            blogTextArea.classList.add('is-invalid');
            return;
        }
        blogTextArea.classList.remove('is-invalid');

        // Reset UI
        errorAlert.classList.add('d-none');
        enhanceBtn.disabled = true;
        btnText.textContent = 'Enhancing...';
        btnLoader.classList.remove('d-none');

        try {
            const response = await fetch('/api/posts/enhance', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify({ content, mode })
            });

            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Failed to enhance content');
            }

            // Display Results
            originalPreview.textContent = content;
            enhancedPreview.textContent = data.data.enhanced_content;
            providerBadge.textContent = 'Powered by ' + (data.data.provider.charAt(0).toUpperCase() + data.data.provider.slice(1));
            previewSection.classList.remove('d-none');
            previewSection.scrollIntoView({ behavior: 'smooth' });

        } catch (error) {
            errorAlert.textContent = error.message;
            errorAlert.classList.remove('d-none');
        } finally {
            enhanceBtn.disabled = false;
            btnText.textContent = '🚀 Enhance with AI';
            btnLoader.classList.add('d-none');
        }
    });

    copyBtn.addEventListener('click', function() {
        navigator.clipboard.writeText(enhancedPreview.textContent).then(() => {
            const originalText = copyBtn.textContent;
            copyBtn.textContent = '✅ Copied!';
            setTimeout(() => copyBtn.textContent = originalText, 2000);
        });
    });
});
</script>
@endsection
