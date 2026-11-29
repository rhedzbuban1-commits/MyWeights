document.addEventListener("DOMContentLoaded", function () {
    const modal = document.getElementById("howItWorksModal");
    const openButton = document.getElementById("howItWorksButton");
    const closeButton = document.getElementById("closeHowModal");

    if (!modal || !openButton || !closeButton) return;

    function openModal() {
        modal.classList.add("active");
        modal.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");
        closeButton.focus();
    }

    function closeModal() {
        modal.classList.remove("active");
        modal.setAttribute("aria-hidden", "true");
        document.body.classList.remove("modal-open");
        openButton.focus();
    }

    openButton.addEventListener("click", function (event) {
        event.preventDefault();
        openModal();
    });

    closeButton.addEventListener("click", closeModal);

    modal.addEventListener("click", function (event) {
        if (event.target === modal) closeModal();
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && modal.classList.contains("active")) {
            closeModal();
        }
    });
});
