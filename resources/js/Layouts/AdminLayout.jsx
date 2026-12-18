import StaffLayout from './StaffLayout';

/** Kept for the existing admin pages; the sidebar now comes from StaffLayout. */
export default function AdminLayout(props) {
    return <StaffLayout {...props} />;
}
