// The options of the upload page are set when the page is loaded
document.addEventListener("DOMContentLoaded", () => {
  const myDropzone = new Dropzone("#my-dropzone", {
    maxFiles: 10,
    maxFilesize: Number(document.querySelector("#max_file_size").value),
    addRemoveLinks: true,
    dictDefaultMessage: uploadTexts.drop_files,
    dictRemoveFile: uploadTexts.remove_file,
    dictCancelUpload: uploadTexts.cancel_upload,
    dictCancelUploadConfirmation: uploadTexts.cancel_upload_confirm,
    dictFileTooBig: `${uploadTexts.file_is_too_large} ({{filesize}} / {{maxFilesize}} MB)`,
    dictInvalidFileType: uploadTexts.file_type_is_not_allowed,
    dictMaxFilesExceeded: uploadTexts.max_files_exceeded,
  });

  myDropzone.on("success", function (files, response) {
    let thumbnail = files.previewElement.querySelector(".dz-filename");
    thumbnail.innerHTML = `<span data-dz-name>
    <a href="${response.downloadlink}">${uploadTexts.download_file}</a>
    </span>`;

    let deleteButton = files.previewElement.querySelector(".dz-remove");
    deleteButton.addEventListener("click", function (e) {
      $.ajax({
        url: "actions/delete_file.php",
        type: "POST",
        data: {
          file_id: response.file_id,
          csrf: document.querySelector("#csrf").value,
        },
        success: function (response) {
          if (response.status == "success") {
            files.previewElement.remove();
          }
        },
      });
    });
  });
});
