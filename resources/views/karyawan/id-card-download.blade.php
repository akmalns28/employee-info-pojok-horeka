<script defer src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const button = document.getElementById('download-pdf-button');
        const card = document.getElementById('print-area');
        const qr = card.querySelector('[data-card-qr]');
        const errorMessage = document.getElementById('id-card-download-error');

        button.addEventListener('click', async () => {
            button.disabled = true;
            errorMessage.hidden = true;

            try {
                await qr.decode();
                let cardBounds;
                let qrBounds;
                const canvas = await window.html2canvas(card, {
                    scale: 2,
                    windowWidth: 1120,
                    backgroundColor: '#ffffff',
                    onclone: (clonedDocument, clonedCard) => {
                        clonedDocument.documentElement.dataset.bsTheme = 'light';
                        clonedDocument.body.append(clonedCard);
                        clonedCard.style.width = '1040px';
                        const clonedQr = clonedCard.querySelector('[data-card-qr]');
                        cardBounds = clonedCard.getBoundingClientRect();
                        qrBounds = clonedQr.getBoundingClientRect();
                        clonedQr.style.visibility = 'hidden';
                    }
                });

                const pdf = new window.jspdf.jsPDF({
                    orientation: 'landscape',
                    unit: 'mm',
                    format: 'a4',
                    compress: true
                });
                const margin = 8;
                const pageWidth = pdf.internal.pageSize.getWidth();
                const pageHeight = pdf.internal.pageSize.getHeight();
                const scale = Math.min((pageWidth - margin * 2) / canvas.width, (pageHeight - margin * 2) / canvas.height);
                const width = canvas.width * scale;
                const height = canvas.height * scale;
                const left = (pageWidth - width) / 2;
                const top = (pageHeight - height) / 2;
                const scaleX = width / cardBounds.width;
                const scaleY = height / cardBounds.height;

                pdf.addImage(canvas, 'PNG', left, top, width, height);
                pdf.addImage(qr, 'PNG', left + (qrBounds.left - cardBounds.left) * scaleX, top + (qrBounds.top - cardBounds.top) * scaleY,
                    qrBounds.width * scaleX, qrBounds.height * scaleY);
                pdf.save(card.dataset.pdfFilename.replace(/[<>:"/\\|?*\x00-\x1f]/g, '-'));
            } catch (error) {
                console.error(error);
                errorMessage.textContent = 'Gagal membuat PDF.';
                errorMessage.hidden = false;
            } finally {
                button.disabled = false;
            }
        });
    });
</script>
