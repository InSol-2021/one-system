{{-- Why an application did not open: see AuthController::ssoLogin() and ResumesSso. --}}
@error('error')
    <div class="os-container pt-6">
        <div class="os-alert os-alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
            <span>{{ $message }}</span>
        </div>
    </div>
@enderror
