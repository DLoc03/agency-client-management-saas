<?php

/**
 * Chuỗi biên bản nghiệm thu PDF (DEC-042 AP-5, BE-037), kết xuất
 * theo locale người tải (locale tài khoản, rồi Accept-Language,
 * cuối cùng tiếng Anh — luật SetApiLocale). Một yêu cầu duyệt là
 * một biên bản; PDF sinh lúc tải, không lưu trữ.
 */
return [
    'title' => 'Biên bản nghiệm thu',
    'record_number' => 'Biên bản #:id',
    'generated_at' => 'Xuất ngày :date (:timezone)',
    'project' => 'Dự án',
    'client' => 'Khách hàng',
    'approval' => 'Yêu cầu duyệt',
    'description' => 'Mô tả',
    'attached_file' => 'File đính kèm',
    'file_version' => 'phiên bản v:version',
    'milestone' => 'Mốc công việc',
    'requested_by' => 'Người gửi yêu cầu',
    'requested_at' => 'Thời gian gửi',
    'due_date' => 'Hạn duyệt',
    'decision' => 'Kết quả duyệt',
    'approved' => 'Đã chấp thuận',
    'changes_requested' => 'Yêu cầu chỉnh sửa',
    'responded_by' => 'Người phản hồi',
    'responded_at' => 'Thời gian phản hồi',
    'response_comment' => 'Bình luận phản hồi',
    'no_comment' => 'Không có bình luận.',
    'footer' => 'Biên bản này được Brewbase xuất từ lịch sử duyệt của dự án, để hai bên lưu giữ khi bàn giao; biên bản không kèm chữ ký điện tử.',
];
