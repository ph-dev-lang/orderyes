(function ($) {
  "use strict";

  /**
   * Show or hide the alternative WhatsApp number field.
   */
  function toggleWhatsAppField() {
    const sameAsBilling = document.getElementById(
      "orderyes_whatsapp_same_as_billing",
    );

    const alternativeField = document.getElementById(
      "orderyes_whatsapp_phone_field",
    );

    if (!sameAsBilling || !alternativeField) {
      return;
    }

    const shouldShow = !sameAsBilling.checked;

    $(alternativeField)
      .toggle(shouldShow)
      .attr("aria-hidden", shouldShow ? "false" : "true");
  }

  /**
   * Initialize checkout behavior.
   */
  $(function () {
    toggleWhatsAppField();

    // Respond when the customer changes the checkbox.
    $(document.body).on(
      "change",
      "#orderyes_whatsapp_same_as_billing",
      toggleWhatsAppField,
    );

    // Reapply visibility after WooCommerce refreshes checkout.
    $(document.body).on("updated_checkout", toggleWhatsAppField);
  });
})(jQuery);
