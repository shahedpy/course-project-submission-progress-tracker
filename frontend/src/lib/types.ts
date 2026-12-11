export type UserRole = 'student' | 'supervisor' | 'admin'
export type ProjectStatus =
  | 'pending'
  | 'submitted'
  | 'under_review'
  | 'approved'
  | 'rejected'

export interface User {
  id: number
  name: string
  username: string
  email?: string
  student_id: string | null
  department: string | null
  section: string | null
  intake: string | null
  designation?: string | null
  avatar_url?: string | null
  must_change_password: boolean
  role: UserRole
}

export interface Course {
  id: number
  code: string
  title: string
  section: string | null
  description: string | null
  projects_count?: number
  students?: User[]
  supervisors?: User[]
}

export interface Submission {
  id: number
  type: 'proposal' | 'final' | 'other'
  source_url: string | null
  document_path: string | null
  notes: string | null
  submitted_at: string
  submitter?: Pick<User, 'id' | 'name'>
}

export interface ProgressReport {
  id: number
  percentage: number
  notes: string
  report_date: string
  user?: Pick<User, 'id' | 'name'>
}

export interface Evaluation {
  id: number
  comments: string
  score: number | null
  result: 'approved' | 'rejected' | 'needs_revision' | null
  reviewer?: Pick<User, 'id' | 'name'>
}

export interface Project {
  id: number
  title: string
  description: string
  github_url: string | null
  status: ProjectStatus
  completion: number
  course: Pick<Course, 'id' | 'code' | 'title'>
  owner: Pick<User, 'id' | 'name'>
  supervisor: Pick<User, 'id' | 'name'> | null
  submissions: Submission[]
  progress_reports: ProgressReport[]
  document_requirements?: ProjectDocumentRequirement[]
  evaluations: Evaluation[]
  deadlines: Deadline[]
  updated_at: string
}

export interface ProjectDocumentSubmission {
  id: number
  file_name: string
  status: 'submitted' | 'approved' | 'revision_requested'
  feedback: string | null
  created_at: string
  submitter?: Pick<User, 'id' | 'name'>
  reviewer?: Pick<User, 'id' | 'name'> | null
}

export interface ProjectDocumentRequirement {
  id: number
  title: string
  description: string | null
  file_type: 'pdf' | 'doc' | 'docx' | 'zip' | 'txt'
  example_file_name: string | null
  latest_submission?: ProjectDocumentSubmission | null
}

export interface Deadline {
  id: number
  title: string
  due_at: string
  overdue?: boolean
  course: Pick<Course, 'id' | 'code' | 'title'> | null
  project: Pick<Project, 'id' | 'title'> | null
}

export interface DashboardData {
  summary: {
    projects: number
    pending: number
    submitted: number
    under_review: number
    approved: number
    rejected: number
    average_completion: number
  }
  projects: Project[]
  deadlines: Deadline[]
}
