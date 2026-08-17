/**
 * Session Timeout Monitor
 * Automatically redirects to logout page when session expires
 */

class SessionMonitor {
    constructor(options = {}) {
        this.checkInterval = options.checkInterval || 60000; // Check every minute
        this.serverCheckInterval = options.serverCheckInterval || 600000; // Periodic server ping (10 minutes)
        this.logoutUrl = options.logoutUrl || '/pages/logout.php';
        this.warningTime = options.warningTime || 300000; // Warn 5 minutes before expiry
        this.sessionTimeout = options.sessionTimeout || 7200000; // 2 hours in ms
        this.onActivityReset = typeof options.onActivityReset === 'function' ? options.onActivityReset : null;

        this.lastActivity = Date.now();
        this.warningShown = false;
        this.intervalId = null;
        this.serverIntervalId = null;

        this.init();
    }

    init() {
        // Start monitoring
        this.startMonitoring();

        // Track user activity
        this.trackActivity();

        // Resume checks when the tab gains focus or becomes visible after sleep
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                this.checkServerSession();
            }
        });
        window.addEventListener('focus', () => {
            this.checkServerSession();
        });

        console.log('Session monitor initialized with', this.sessionTimeout / 1000 / 60, 'minute timeout');

        // Seed any listeners with the initial timestamp
        this.invokeActivityCallback(new Date(this.lastActivity), 'init');
    }

    invokeActivityCallback(timestamp, source = 'activity') {
        if (typeof this.onActivityReset === 'function') {
            try {
                this.onActivityReset(timestamp, source);
            } catch (error) {
                console.warn('Session activity callback failed:', error?.message || error);
            }
        }
    }

    handleActivityReset(source = 'activity') {
        this.lastActivity = Date.now();
        this.warningShown = false;
        this.invokeActivityCallback(new Date(this.lastActivity), source);
    }

    startMonitoring() {
        this.intervalId = setInterval(() => {
            this.checkSession();
        }, this.checkInterval);

        // Periodic server-side session validation to catch expired sessions even without user clicks
        this.serverIntervalId = setInterval(() => {
            this.lastKeepAlive = Date.now();
            this.checkServerSession();
        }, this.serverCheckInterval);
    }

    trackActivity() {
        // Track user interactions to reset timeout
        const events = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart', 'click'];

        events.forEach(event => {
            document.addEventListener(event, () => {
                this.handleActivityReset('user');
                // Opportunistic keep-alive: if it has been a while since last server ping, refresh
                if (!this.lastKeepAlive || (Date.now() - this.lastKeepAlive) > this.serverCheckInterval) {
                    this.lastKeepAlive = Date.now();
                    this.checkServerSession();
                }
            }, true);
        });
    }

    async checkSession() {
        const timeElapsed = Date.now() - this.lastActivity;
        const timeRemaining = this.sessionTimeout - timeElapsed;

        // Check if user has suppressed session warnings (using cookie like other "Don't show again" features)
        const warningsSuppressed = this.getCookie('suppressSessionWarnings') === 'true';

        // Show warning if close to expiry and not suppressed
        if (timeRemaining <= this.warningTime && !this.warningShown && !warningsSuppressed) {
            this.showExpiryWarning(Math.ceil(timeRemaining / 1000 / 60));
            this.warningShown = true;
        }

        // Check server-side session status
        if (timeElapsed >= this.sessionTimeout) {
            await this.checkServerSession();
        }
    }

    async checkServerSession() {
        try {
            const response = await fetch('/check_session.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ check: 'session' })
            });

            const result = await response.json();

            if (!result.valid) {
                console.log('Session expired, redirecting to logout...');
                this.logout();
                return false;
            }
            // Successful ping counts as activity; reset timer and warning state
            this.handleActivityReset('server');
            return true;
        } catch (error) {
            console.warn('Session check failed, will retry soon:', error?.message || error);
            // Gracefully retry instead of logging out immediately on transient errors
            if (!this.retryTimer) {
                this.retryTimer = setTimeout(() => {
                    this.retryTimer = null;
                    this.checkServerSession();
                }, 30000); // retry in 30s
            }
            return false;
        }
    }

    showExpiryWarning(minutesRemaining) {
        const self = this; // Capture context for button handlers

        // Ensure minutesRemaining is a valid number
        const mins = (typeof minutesRemaining === 'number' && !isNaN(minutesRemaining))
            ? Math.max(1, Math.ceil(minutesRemaining))
            : 5; // Default to 5 minutes if undefined

        if (typeof showDialog === 'function') {
            // Create temporary global functions for button handlers
            window.sessionWarningContinue = function () {
                self.handleActivityReset('warning-continue');
                if (typeof closeDialog === 'function') {
                    closeDialog();
                }
                // Clean up temporary function
                delete window.sessionWarningContinue;
            };

            window.sessionWarningLogout = function () {
                if (typeof closeDialog === 'function') {
                    closeDialog();
                }
                window.location.href = '/pages/login.php?action=logout';
                // Clean up temporary function
                delete window.sessionWarningLogout;
            };

            // Use existing dialog system (non-modal so user can continue working)
            showDialog({
                title: `
                    <div style="display: flex; justify-content: space-between; align-items: center; width: 100%; gap: 40px;">
                        <span>Session Expiring Soon</span>
                        <div class="info-panel-dont-show" style="font-size: 11px; margin: 0; display: flex; align-items: center; gap: 4px;">
                            <input type="checkbox" id="dontShowSessionWarning" onchange="handleSessionWarningCheckbox()" style="margin: 0; vertical-align: middle;">
                            <label for="dontShowSessionWarning" style="margin: 0; cursor: pointer; color: white; line-height: 1;">Don't show again</label>
                        </div>
                    </div>
                `,
                dialogMsg: `
                    <div style="text-align: center; padding: 20px;">
                        <p><strong>Your session will expire in approximately ${mins} minute(s).</strong></p>
                        <p>Any unsaved work will be lost.</p>
                        <p>Continue working to extend your session, or save your work now.</p>
                    </div>
                `,
                rightButtons: [
                    {
                        text: 'Continue Working',
                        class: 'btn-primary',
                        onclick: 'sessionWarningContinue()'
                    },
                    {
                        text: 'Logout Now',
                        class: 'btn-secondary',
                        onclick: 'sessionWarningLogout()'
                    }
                ]
            });
        } else {
            // Fallback to alert
            const continueWorking = confirm(`Your session will expire in approximately ${mins} minute(s). Click OK to continue working, or Cancel to logout now.`);
            if (continueWorking) {
                this.handleActivityReset('warning-continue');
            } else {
                this.logout();
            }
        }
    }

    logout() {
        // Clear monitoring
        if (this.intervalId) {
            clearInterval(this.intervalId);
        }

        console.log('Redirecting to logout page...');
        window.location.href = this.logoutUrl;
    }

    getCookie(name) {
        const value = `; ${document.cookie}`;
        const parts = value.split(`; ${name}=`);
        if (parts.length === 2) return parts.pop().split(';').shift();
        return null;
    }

    destroy() {
        if (this.intervalId) {
            clearInterval(this.intervalId);
        }
        if (this.serverIntervalId) {
            clearInterval(this.serverIntervalId);
        }
    }
}

// Auto-initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function () {
    // Only initialize if user is logged in
    if (typeof HOA_CONFIG !== 'undefined' && HOA_CONFIG.session && HOA_CONFIG.session.isLoggedIn) {
        const activityIndicator = document.getElementById('sessionActivityTimestamp');
        const updateActivityIndicator = activityIndicator ? (timestamp, source) => {
            const label = source === 'server' ? 'Server ping' : 'Activity';
            const formattedTime = timestamp instanceof Date ? timestamp.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '';
            const textNode = activityIndicator.querySelector('.session-activity-text');

            if (textNode) {
                textNode.textContent = formattedTime ? `${label}: ${formattedTime}` : `${label}`;
            } else {
                activityIndicator.textContent = formattedTime ? `${label}: ${formattedTime}` : `${label}`;
            }
        } : null;

        window.sessionMonitor = new SessionMonitor({
            sessionTimeout: (HOA_CONFIG.timeouts?.session_timeout || 7200) * 1000, // Convert to ms
            logoutUrl: '/pages/logout.php',
            onActivityReset: updateActivityIndicator
        });

        if (updateActivityIndicator) {
            updateActivityIndicator(new Date(), 'init');
        }
    }
});