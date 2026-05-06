if (typeof (rtfl_jquery) === 'undefined') {
    rtfl_jquery = jQuery.noConflict();
}

rtfl = window.rtfl || {};

(function (rtfl) {

    let Url = retainful_localize_data?.ajax_url ?? '';
    /**
     * Validate email address
     * @param {string} value - Email address to validate
     * @returns {boolean} - True if valid, false otherwise
     */
    function validateEmail(value) {
        var valid = true;
        if (!value || value.trim() === '') {
            return false;
        }
        if (value.indexOf('@') === -1) {
            valid = false;
        } else {
            var parts = value.split('@');
            if (parts.length !== 2 || !parts[0] || !parts[1]) {
                valid = false;
            } else {
                var domain = parts[1];
                if (domain.indexOf('.') === -1) {
                    valid = false;
                } else {
                    var domainParts = domain.split('.');
                    var ext = domainParts[domainParts.length - 1];
                    if (!ext || ext.length > 14 || ext.length < 2) {
                        valid = false;
                    }
                }
            }
        }
        return valid;
    }

    /**
     * Validate phone number
     * @param {string} value - Phone number to validate
     * @returns {boolean} - True if valid, false otherwise
     */
    function validatePhone(value) {
        if (!value || value.trim() === '') {
            return false;
        }
        // Remove common phone number characters for validation
        var cleaned = value.replace(/[\s\-\(\)\+]/g, '');
        // Check if it contains only digits and has reasonable length (at least 7 digits, max 15)
        return /^\d+$/.test(cleaned) && cleaned.length >= 7 && cleaned.length <= 15;
    }

    /**
     * Update checkout and track user data
     * @param {string} email - User email
     * @param {string} phone - User phone
     * @param {object} guestData - Guest data object
     */
    function updateCheckout(email, phone, guestData) {
        if (!Url) {
            return;
        }

        // Validate email if provided
        if (email && email.trim() !== '' && !validateEmail(email)) {
            // Invalid email, don't send request
            return;
        }

        if ( email && validateEmail( email ) ) {
            var previous = sessionStorage.getItem( 'rtfl_customer_email' );
            sessionStorage.setItem( 'rtfl_customer_email', email );
            // Notify product-view tracker that a customer was just identified
            if ( previous !== email ) {
                rtfl_jquery( document ).trigger( 'rtfl:customer_identified', [ email ] );
            }
        }

        // Validate phone if provided
        if (phone && phone.trim() !== '' && !validatePhone(phone)) {
            // Invalid phone, don't send request
            return;
        }

        // Add nonce to the request data
        if (typeof retainful_localize_data !== 'undefined' && retainful_localize_data.nonce) {
            guestData.nonce = retainful_localize_data.nonce;
        }

        rtfl_jquery.ajax({
            url: Url,
            type: "POST",
            dataType: 'json',
            data: guestData,
            success: function(response) {
                // Cart tracking updated successfully
                if (response && response.success) {
                    // Optionally trigger cart sync after user data is updated
                }
            },
            error: function(xhr, status, error) {
                // Handle error silently or log if needed
                console.error('Retainful: Failed to track user data', error);
            }
        });
    }

    // Track cart when checkout email field updates (Traditional WooCommerce Checkout)
    // Support both old selector (rnoc_allow_gdpr) and new selector (rtfl_allow_gdpr) for backward compatibility
    rtfl_jquery(document).on('change', 'input#billing_email,input#billing_first_name,input#billing_last_name,input#billing_phone,input#rtfl_allow_gdpr,input#rnoc_allow_gdpr,input#rtfl_sms_consent', function () {
        var rnoc_phone = rtfl_jquery("#billing_phone").val();
        var rnoc_email = rtfl_jquery("#billing_email").val();
        var ship_to_bill = rtfl_jquery("#ship-to-different-address-checkbox:checked").length;

        // Get marketing consent checkbox value (support both old and new selectors)
        var marketing_consent_checkbox = rtfl_jquery('input#rtfl_allow_gdpr');
        if (marketing_consent_checkbox.length === 0) {
            marketing_consent_checkbox = rtfl_jquery('input#rnoc_allow_gdpr');
        }
        var allow_gdpr = marketing_consent_checkbox.is(':checked');

        // Get SMS consent checkbox value
        var sms_consent_checkbox = rtfl_jquery('input#rtfl_sms_consent');
        var sms_consent = sms_consent_checkbox.is(':checked');
        var guest_data = {
            billing_first_name: rtfl_jquery('#billing_first_name').val(),
            billing_last_name: rtfl_jquery('#billing_last_name').val(),
            billing_company: rtfl_jquery('#billing_company').val(),
            billing_address_1: rtfl_jquery('#billing_address_1').val(),
            billing_address_2: rtfl_jquery('#billing_address_2').val(),
            billing_city: rtfl_jquery('#billing_city').val(),
            billing_state: rtfl_jquery('#billing_state').val(),
            billing_postcode: rtfl_jquery('#billing_postcode').val(),
            billing_country: rtfl_jquery('#billing_country').val(),
            billing_phone: rtfl_jquery('#billing_phone').val(),
            billing_email: rtfl_jquery('#billing_email').val(),
            ship_to_billing: ship_to_bill,
            order_notes: rtfl_jquery('#order_comments').val(),
            shipping_first_name: rtfl_jquery('#shipping_first_name').val(),
            shipping_last_name: rtfl_jquery('#shipping_last_name').val(),
            shipping_company: rtfl_jquery('#shipping_company').val(),
            shipping_address_1: rtfl_jquery('#shipping_address_1').val(),
            shipping_address_2: rtfl_jquery('#shipping_address_2').val(),
            shipping_city: rtfl_jquery('#shipping_city').val(),
            shipping_state: rtfl_jquery('#shipping_state').val(),
            shipping_postcode: rtfl_jquery('#shipping_postcode').val(),
            shipping_country: rtfl_jquery('#shipping_country').val(),
            allow_gdpr: allow_gdpr,
            sms_consent: sms_consent,
            cart_token: localStorage.getItem('retainful_ac_cart_token'),
            action: 'rnoc_track_user_data'
        };

        updateCheckout(rnoc_email, rnoc_phone, guest_data);
    });

    // Track cart when checkout email field updates (WooCommerce Blocks Checkout)
    // Block Checkout uses name attributes with namespace format: rtfl--allow_gdpr or data attributes
    // We need to listen for multiple possible selectors to catch all cases
    rtfl_jquery(document).on('change', '.wp-block-woocommerce-checkout input[type="email"],.wp-block-woocommerce-checkout input[type="tel"],.wp-block-woocommerce-checkout input[name*="rtfl"],.wp-block-woocommerce-checkout input[name*="rnoc"],.wp-block-woocommerce-checkout input[id*="rtfl"],.wp-block-woocommerce-checkout input[id*="rnoc"]', function () {
        
        var rnoc_email = rtfl_jquery(".wp-block-woocommerce-checkout input[type='email']").first().val();
        var rnoc_phone = rtfl_jquery(".wp-block-woocommerce-checkout input[type='tel']").first().val();

        // Get marketing consent checkbox value
        // Block Checkout converts rtfl/allow_gdpr to name="rtfl--allow_gdpr" or similar format
        var marketing_consent_checkbox =
        rtfl_jquery('.wp-block-woocommerce-checkout #contact-rtfl-allow_gdpr').length
            ? rtfl_jquery('.wp-block-woocommerce-checkout #contact-rtfl-allow_gdpr')
            : rtfl_jquery('.wp-block-woocommerce-checkout #order-rtfl-allow_gdpr');
        
         var allow_gdpr = marketing_consent_checkbox.is(':checked');

        // Get SMS consent checkbox value
        // Block Checkout converts rtfl/sms_consent to name="rtfl--sms_consent" or similar format
        var sms_consent_checkbox =
        rtfl_jquery('.wp-block-woocommerce-checkout #billing-rtfl-sms_consent').length
            ? rtfl_jquery('.wp-block-woocommerce-checkout #billing-rtfl-sms_consent')
            : rtfl_jquery('.wp-block-woocommerce-checkout #order-rtfl-sms_consent');

        var sms_consent = sms_consent_checkbox.is(':checked');


        var guest_data = {
            billing_first_name: rtfl_jquery('.wp-block-woocommerce-checkout #billing-first_name').first().val() || '',
            billing_last_name: rtfl_jquery('.wp-block-woocommerce-checkout #billing-last_name').first().val() || '',
            billing_address_1: rtfl_jquery('.wp-block-woocommerce-checkout #billing-address_1').first().val() || '',
            billing_address_2: rtfl_jquery('.wp-block-woocommerce-checkout #billing-address_2').first().val() || '',
            billing_city: rtfl_jquery('.wp-block-woocommerce-checkout #billing-city').first().val() || '',
            billing_postcode: rtfl_jquery('.wp-block-woocommerce-checkout #billing-postcode').first().val() || '',
            billing_phone: rnoc_phone || '',
            billing_email: rnoc_email || '',
            allow_gdpr: allow_gdpr,
            sms_consent: sms_consent,
            ship_to_billing: 1,
            cart_token: localStorage.getItem('retainful_ac_cart_token'),
            action: 'rnoc_track_user_data'
        };

        updateCheckout(rnoc_email, rnoc_phone, guest_data);
    });

    rtfl_jquery(document).on("retainful-form-submitted", function (e, email) {
        if (e.email === undefined) {
            return;
        }
        var guest_data = {
            action: 'rnoc_track_user_data',
            billing_email: e.email
        };
        updateCheckout(e.email, '', guest_data);
    });


    rtfl_jquery(document).ready(function(){
        maybeTrack();
        // This runs when a product page is viewed
        /*if (typeof retainful_localize_data !== 'undefined' &&
            retainful_localize_data.viewed_product &&
            retainful_localize_data.viewed_product.product_id) {

            var productData = retainful_localize_data.viewed_product;
            var productId = productData.product_id;
            var quantity = productData.quantity || 0;

            window.wc_product = {
                id: productId,
                quantity: quantity
            };

        
        }*/
    });
    var trackingConfig = (typeof retainful_localize_data !== 'undefined')
    ? retainful_localize_data.viewed_product_tracking
    : null;

    if ( !trackingConfig || !trackingConfig.enabled ) return;

    var viewedProduct = (typeof retainful_localize_data !== 'undefined')
        ? retainful_localize_data.viewed_product
    : null;

    if ( !viewedProduct || !viewedProduct.product_id ) return;

    var productId    = parseInt( viewedProduct.product_id, 10 );
    var dedupMinutes = parseInt( trackingConfig.dedup_window || 30, 10 );

    /**
     * Get identified email: PHP-injected (logged in / WC session) OR
     * stored by the checkout field tracker in sessionStorage.
     */
    function getIdentifiedEmail() {
        // PHP-injected email (logged-in user or existing WC session)
        if ( trackingConfig.customer_email && trackingConfig.customer_email !== '' ) {
            return trackingConfig.customer_email;
        }
        // Written by the checkout field onChange handler when guest types email
        return sessionStorage.getItem( 'rtfl_customer_email' ) || '';
    }

    function isProductTrackEnabled() {
        return trackingConfig && trackingConfig.enabled;
    }

    /**
     * Check if this product view was already sent within the dedup window.
     * Key: rtfl_pv_{email_hash}_{product_id}
     * Value: timestamp of last send
     */
    function isDuplicate( email, productId ) {
        var key  = 'rtfl_pv_' + hashString( email ) + '_' + productId;
        var last = sessionStorage.getItem( key );
        if ( !last ) return false;
        var elapsed = ( Date.now() - parseInt( last, 10 ) ) / 1000 / 60; // minutes
        return elapsed < dedupMinutes;
    }

    function markAsSent( email, productId ) {
        var key = 'rtfl_pv_' + hashString( email ) + '_' + productId;
        sessionStorage.setItem( key, Date.now().toString() );
    }

    /** Tiny non-cryptographic hash — just enough for a sessionStorage key */
    function hashString( str ) {
        var h = 0;
        for ( var i = 0; i < str.length; i++ ) {
            h = ( Math.imul( 31, h ) + str.charCodeAt( i ) ) | 0;
        }
        return Math.abs( h ).toString( 36 );
    }

    function sendViewedProductEvent( email ) {
        if ( !Url || !email ) return;
        var isEnabled = isProductTrackEnabled();
        if( !isEnabled ) return;
        rtfl_jquery.ajax({
            url:      Url,
            type:     'POST',
            dataType: 'json',
            data: {
                action:     'rtfl_track_product_viewed',
                nonce:      retainful_localize_data.nonce,
                product_id: productId,
                email:      email,
            },
            success: function ( response ) {
                if ( response && response.success ) {
                    markAsSent( email, productId );
                }
            },
            error: function () {
                // Silent — non-critical tracking event
            }
        });
    }

    /**
     * Main entry: fire once on page load if customer is identified.
     * If not yet identified (anonymous visitor), listen for the checkout
     * field tracker to capture the email and fire then.
     */
    function maybeTrack() {
        var isEnabled = isProductTrackEnabled();
        if( !isEnabled ) return;
        var email = getIdentifiedEmail();
        if ( email && !isDuplicate( email, productId ) ) {
            if(typeof productId == 'undefined') return;
            sendViewedProductEvent( email );
            return;
        }

        // Anonymous visitor — wait for email identification from checkout tracker.
        // The checkout onChange handler stores email in sessionStorage as
        // 'rtfl_customer_email'; we listen for a custom event it dispatches.
        /*rtfl_jquery( document ).one( 'rtfl:customer_identified', function ( e, identifiedEmail ) {
            if ( identifiedEmail && !isDuplicate( identifiedEmail, productId ) ) {
                sendViewedProductEvent( identifiedEmail );
            }
        });*/
    }
})(rtfl_jquery);
