
function initDataTable(
    element,
    data = null,
    columns = null,
    addOptions = null,
) {
    if (!element) {
        toastr.error("Không tìm thấy bảng dữ liệu");
        return;
    }

    let options = {
        paging: true,
        lengthChange: true,
        searching: true,
        ordering: true,
        info: true,
        autoWidth: true,
        responsive: true,
        language: {
            emptyTable: "Không có dữ liệu",
            info: "Hiển thị _START_ đến _END_ của _TOTAL_ bản ghi",
            infoEmpty: "Hiển thị 0 đến 0 của 0 bản ghi",
            infoFiltered: "(lọc từ _MAX_ tổng số bản ghi)",
            infoPostFix: "",
            thousands: ",",
            lengthMenu: "Số lượng  hiển thị _MENU_ ",
            loadingRecords: "Đang tải...",
            processing: "Đang xử lý...",
            search: "Tìm kiếm:",
            zeroRecords: "Không tìm thấy kết quả nào",
            paginate: {
                first: "<<",
                last: ">>",
                next: ">",
                previous: "<",
            },
            aria: {
                sortAscending: ": sắp xếp cột tăng dần",
                sortDescending: ": sắp xếp cột giảm dần",
            },
        },
        dom:
            "<'row mb-2'" +
            "<'col-sm-6 d-flex align-items-center justify-conten-start dt-toolbar'l>" +
            "<'col-sm-6 d-flex align-items-center justify-content-end dt-toolbar'f>" +
            ">" +
            "<'table-responsive'tr>" +
            "<'row'" +
            "<'col-sm-12 col-md-5 d-flex align-items-center justify-content-center justify-content-md-start'i>" +
            "<'col-sm-12 col-md-7 d-flex align-items-center justify-content-center justify-content-md-end'p>" +
            ">",
    };

    if (data && columns) {
        options.data = data;
        options.columns = columns;
    } else {
        console.log(`Trống Data hoặc column`);
    }
    if (addOptions) {
        options = {
            ...options,
            ...addOptions,
        };
    }

    if ($.fn.DataTable.isDataTable(`#${element}`)) {
        $(`#${element}`).DataTable().clear().destroy();
    }

    $(`#${element}`).DataTable(options);
}

function deleteConfirmByHref(element, ajax = true) {
    element.preventDefault();
    let href;
    if (element.currentTarget.tagName.toLowerCase() === "a") {
        href = element.currentTarget.href;
    } else {
        href = element.currentTarget.getAttribute("href");
    }
    Swal.fire({
        title: `Cảnh báo xóa !`,
        html:
            element.currentTarget.getAttribute("data-message") ??
            "Bạn có chắc chắn muốn xóa không ?",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "Đồng ý",
        cancelButtonText: "Hủy",
        timer: 10000,
        reverseButtons: true,
    }).then(function (result) {
        if (result.value) {
            if (ajax) {
                $.ajax({
                    url: href,
                    type: "GET",
                    processData: false,
                    contentType: false,
                    success: function (response) {
                        toastr.success("Bạn đã xóa thành công ","Thông báo ");
                        setTimeout(() => {
                            window.location.reload();
                        }, 1000);
                    },
                    error: function (response) {
                        Swal.fire(
                            "Lỗi!",
                            response.message || "Đã có lỗi xảy ra",
                            "error",
                        );
                    },
                });
            } else {
                window.location.href = href;
            }
        } else if (result.dismiss === "cancel") {
        }
    });
    // Set the options that I want
    toastr.options = {
        closeButton: true,
        debug: false,
        newestOnTop: false,
        progressBar: true,
        positionClass: "toast-top-right",
        preventDuplicates: false,
        onclick: null,
        showDuration: "300",
        hideDuration: "1000",
        timeOut: "5000",
        extendedTimeOut: "1000",
        showEasing: "swing",
        hideEasing: "linear",
        showMethod: "fadeIn",
        hideMethod: "fadeOut",
    };
}
async function copyToClipboard(text,notificationText='Đã sao chép vào clipboard') {
  try {
    await navigator.clipboard.writeText(textToCopy);
    swal.fire({
      icon: 'success',
      title: notificationText,
      showConfirmButton: false,
      timer: 1500
    });
  } catch (err) {
    swal.fire({
      icon: 'error',
      title: 'Sao chép thất bại',
      text: 'Vui lòng sao chép thủ công',
    });
    // Xử lý lỗi (ví dụ: thông báo cho người dùng rằng copy thất bại)
  }
}