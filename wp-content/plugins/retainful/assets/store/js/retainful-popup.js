if (typeof (rtfl_jquery) === 'undefined') {
    rtfl_jquery = jQuery.noConflict();
}

rtfl = window.rtfl || {};

(function (rtfl) {
    let popupData = typeof retainful_popup_localize_data !== 'undefined' ? retainful_popup_localize_data.popup_data : null;
    // Check if popup data exists and has content
    if (popupData && popupData.is_connected) {
        if(popupData.connection_type === 'woocommerce'){
            let processedData = popupData.data;
            // If it's a JSON string, parse it first
           // Backend stores retainful_popup_json as json_encode() in RestApi::updateOptions,
            // so `data` is often a JSON string here — must parse (popupData itself is always an object).
            if (typeof processedData === 'string' && processedData.trim() !== '') {
                try {
                    processedData = JSON.parse(processedData);
                } catch (e) {
                    console.error('Retainful: Failed to parse popup JSON', e);
                    processedData = [];
                }
            }

            // If it's an array, use the array as-is (popup engine expects array format)
            if (processedData && Array.isArray(processedData) && processedData.length > 0) {
                window.RtlPopup = processedData;
            } 
            // If it's an object with keys, wrap it in an array
            else if (processedData && typeof processedData === 'object' && Object.keys(processedData).length > 0) {
                window.RtlPopup = [processedData];
            }
        }else if(popupData.connection_type === 'wordpress'){
            window.RETAINFUL_ORGANIZATION_UUID = popupData.data;
            if(popupData.organization_uuid){
                localStorage.setItem('RETAINFUL_ORGANIZATION_UUID', popupData.organization_uuid);
            }
        }
    }

    //popup js
    rtfl_jquery(document).on('wc-retainful-popup-coupon',function (event){
        if(event.coupon_code){
            // Prepare request data
            var requestData = {
                action: 'retainful_set_popup_coupon_code',
                coupon_code: event.coupon_code
            };

            // Add nonce for security verification
            if (typeof retainful_popup_localize_data !== 'undefined' && retainful_popup_localize_data.nonce) {
                requestData.nonce = retainful_popup_localize_data.retainful_coupon_nonce;
            }

            jQuery.ajax({
                url: retainful_popup_localize_data.ajax_url,
                headers: {},
                method: 'POST',
                dataType: 'json',
                data: requestData,
                success: function (response) {
                    if (response && response.success) {
                        //console.log('Retainful: Coupon code added to session', event.coupon_code);
                    } else {
                        //console.warn('Retainful: Failed to add coupon code', response.data?.message);
                    }
                },
                error: function (response) {
                    console.error('Retainful: Error adding coupon code to session');
                }
            });
        }
    });

    rtfl_jquery(document).on('wc-retainful-popup-redirect',function (event){
        if(event.redirect_url.url){
            sessionStorage.setItem("rnocp_popup_redirect", event.redirect_url.url);
            sessionStorage.setItem("rnocp_popup_redirect_type", event.redirect_url.type);
            let single_page = rtfl_jquery('body').hasClass('single-product')
            if (event.redirect_url.url !== null && !single_page ) {
                setTimeout(function() {
                    sessionStorage.removeItem('rnocp_popup_redirect');
                    sessionStorage.removeItem('rnocp_popup_redirect_type');
                    window.open( event.redirect_url.url, event.redirect_url.type);
                }, retainful_popup_localize_data.popup_redirect_timeout);
            }
        }
    });
    rtfl_jquery(document).ready(function(){
        setTimeout(function() {
            let redirect_url = sessionStorage.getItem('rnocp_popup_redirect');
            let redirect_type = sessionStorage.getItem('rnocp_popup_redirect_type');
            if(redirect_url !== null) {
                var currentUrl = window.location.href;
                if (redirect_url !== currentUrl) {
                    sessionStorage.removeItem('rnocp_popup_redirect');
                    sessionStorage.removeItem('rnocp_popup_redirect_type');
                    window.open( redirect_url, redirect_type);
                }
            }
        }, retainful_popup_localize_data.popup_redirect_timeout);
    });
})(rtfl_jquery);