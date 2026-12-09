// Toastr Configuration
// Long error toasts: show short message in toast, full message in console
const TOAST_MAX_LENGTH = 140;
toastr.options = {
    closeButton: true,
    debug: false,
    newestOnTop: true,
    progressBar: true,
    positionClass: 'toast-top-right',
    preventDuplicates: true,
    onclick: null,
    showDuration: '300',
    hideDuration: '500',
    timeOut: '3000',
    extendedTimeOut: '1000',
    showEasing: 'swing',
    hideEasing: 'linear',
    showMethod: 'fadeIn',
    hideMethod: 'fadeOut'
};

// Global Toast Function
// Types: 'success', 'error', 'warning', 'info'
function showToast(msg, type) {
    type = type || 'info';
    // Convert objects/Errors to string safely
    if (msg && typeof msg !== 'string') msg = JSON.stringify(msg) || String(msg);
    // Strip HTML tags for length measurement
    const plain = msg.replace(/<[^>]+>/g, '');
    // Long message: show short toast, full message in console
    if (plain.length > TOAST_MAX_LENGTH || (plain.match(/\n/g) || []).length >= 2) {
        // Short version: first sentence up to 100 chars at word boundary
        let short = msg.trim();
        const sentenceEnd = short.indexOf('. ');
        if (sentenceEnd !== -1 && sentenceEnd <= 100) {
            short = short.substring(0, sentenceEnd + 1);
        } else {
            // Cut at 100 characters at word boundary
            if (short.length > 100) {
                short = short.substring(0, 100);
                const lastSpace = short.lastIndexOf(' ');
                if (lastSpace !== -1) short = short.substring(0, lastSpace);
                short += '…';
            }
        }
        short += ' See the browser console (F12) for details.';
        // Log full message once
        console.log('[Toast ' + type.toUpperCase() + ']', msg);
        // Map type to toastr method: danger->error, success->success, warning->warning, info->info
        const toastrMethod = type === 'danger' ? 'error' : type;
        toastr[toastrMethod](short);
    } else {
        console.log('[Toast ' + type.toUpperCase() + ']', msg);
        // Map type to toastr method: danger->error, success->success, warning->warning, info->info
        const toastrMethod = type === 'danger' ? 'error' : type;
        toastr[toastrMethod](msg);
    }
}
