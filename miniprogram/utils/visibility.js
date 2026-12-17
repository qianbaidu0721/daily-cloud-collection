function getVisibilityLabel(cloud) {
  const { is_public: isPublic, sec_check_status: status } = cloud;
  if (status === 'risky' || status === 'review') return '暂未公开';
  if (!isPublic) return '仅自己可见';
  if (status === 'pending') return '待审核';
  return '已上广场';
}

module.exports = { getVisibilityLabel };
