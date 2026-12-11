import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react'
import {
  Activity,
  ArrowUpRight,
  BookOpen,
  CalendarDays,
  CheckCircle2,
  ClipboardList,
  FileText,
  GitBranch,
  GraduationCap,
  KeyRound,
  LayoutDashboard,
  LogOut,
  Pencil,
  Plus,
  ShieldCheck,
  UserRound,
  Users,
} from 'lucide-react'
import { api, apiRequest, downloadProjectDocumentFile, downloadSubmission, tokenKey } from '@/lib/api'
import type {
  Course,
  DashboardData,
  Deadline,
  Project,
  ProjectDocumentRequirement,
  ProjectDocumentSubmission,
  ProjectStatus,
  User,
} from '@/lib/types'
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Progress } from '@/components/ui/progress'
import { Separator } from '@/components/ui/separator'
import { Skeleton } from '@/components/ui/skeleton'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'

type Page = 'overview' | 'projects' | 'courses' | 'deadlines' | 'users' | 'profile'
type ProjectAction = 'submit' | 'report' | 'review' | null

const navigation: { id: Page; label: string; icon: typeof LayoutDashboard }[] = [
  { id: 'overview', label: 'Overview', icon: LayoutDashboard },
  { id: 'projects', label: 'Projects', icon: ClipboardList },
  { id: 'courses', label: 'Courses', icon: BookOpen },
  { id: 'deadlines', label: 'Deadlines', icon: CalendarDays },
  { id: 'users', label: 'Users', icon: Users },
  { id: 'profile', label: 'Profile', icon: UserRound },
]

const statusNames: Record<ProjectStatus, string> = {
  pending: 'Pending',
  submitted: 'Submitted',
  under_review: 'Under review',
  approved: 'Approved',
  rejected: 'Needs revision',
}

function initials(name: string): string {
  return name
    .split(' ')
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase()
}

function studentDetails(user: User): string {
  return [
    user.student_id ? `ID ${user.student_id}` : null,
    user.department,
    user.section ? `Section ${user.section}` : null,
    user.intake ? `Intake ${user.intake}` : null,
  ]
    .filter(Boolean)
    .join(' · ')
}

function StudentRosterItem({
  student,
  showDepartment = false,
}: {
  student: User
  showDepartment?: boolean
}) {
  const details = [
    student.student_id ? `ID ${student.student_id}` : null,
    student.section ? `Section ${student.section}` : null,
    student.intake ? `Intake ${student.intake}` : null,
  ].filter(Boolean)

  return (
    <div className="flex min-w-0 items-center gap-3 py-2">
      <Avatar className="size-8 shrink-0">
        <AvatarImage alt="" src={student.avatar_url ?? undefined} />
        <AvatarFallback>{initials(student.name)}</AvatarFallback>
      </Avatar>
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-medium">{student.name}</p>
        <p className="truncate text-xs text-muted-foreground">
          {details.join(' · ') || `@${student.username}`}
        </p>
        {showDepartment && student.department && (
          <p className="truncate text-xs text-muted-foreground">{student.department}</p>
        )}
      </div>
    </div>
  )
}

function CourseStudentRoster({
  students,
  onViewAll,
}: {
  students: User[]
  onViewAll: () => void
}) {
  const orderedStudents = [...students].sort((left, right) => left.name.localeCompare(right.name))

  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between">
        <p className="flex items-center gap-2 font-medium">
          <Users className="size-4 text-muted-foreground" />
          Students
        </p>
        <Badge variant="outline">{students.length}</Badge>
      </div>
      {orderedStudents.length > 0 ? (
        <ul className="divide-y rounded-lg border px-3">
          {orderedStudents.slice(0, 3).map((student) => (
            <li key={student.id}>
              <StudentRosterItem student={student} />
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-muted-foreground">No students assigned</p>
      )}
      {students.length > 3 && (
        <Button
          className="h-auto px-0 py-1"
          size="sm"
          type="button"
          variant="link"
          onClick={onViewAll}
        >
          View all {students.length} students
        </Button>
      )}
    </div>
  )
}

function localDate(): string {
  const date = new Date()
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
    .toISOString()
    .slice(0, 10)
}

function localDateTime(value: string): string {
  const date = new Date(value)
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
    .toISOString()
    .slice(0, 16)
}

function formatDate(value: string): string {
  return new Intl.DateTimeFormat(undefined, {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  }).format(new Date(value))
}

function StatusBadge({ status }: { status: ProjectStatus }) {
  const colors: Record<ProjectStatus, string> = {
    pending: 'border-amber-200 bg-amber-50 text-amber-800',
    submitted: 'border-blue-200 bg-blue-50 text-blue-800',
    under_review: 'border-violet-200 bg-violet-50 text-violet-800',
    approved: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    rejected: 'border-rose-200 bg-rose-50 text-rose-800',
  }

  return (
    <Badge variant="outline" className={colors[status]}>
      {statusNames[status]}
    </Badge>
  )
}

function AuthScreen({
  onLogin,
  busy,
  error,
}: {
  onLogin: (login: string, password: string) => Promise<void>
  busy: boolean
  error: string | null
}) {
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    await onLogin(String(form.get('login')), String(form.get('password')))
  }

  return (
    <main className="grid min-h-screen lg:grid-cols-[1fr_0.85fr]">
      <section className="relative hidden flex-col justify-between overflow-hidden bg-slate-950 p-12 text-white lg:flex">
        <div className="absolute -right-32 -top-32 size-96 rounded-full bg-blue-500/20 blur-3xl" />
        <div className="absolute -bottom-48 -left-20 size-[32rem] rounded-full bg-indigo-500/20 blur-3xl" />
        <div className="relative flex items-center gap-3">
          <div className="grid size-11 place-items-center rounded-xl bg-white text-slate-950">
            <GraduationCap className="size-6" />
          </div>
          <span className="font-semibold tracking-tight">CPSPT</span>
        </div>
        <div className="relative max-w-xl">
          <Badge className="mb-6 border-white/15 bg-white/10 text-white hover:bg-white/10">
            Course project workspace
          </Badge>
          <h1 className="text-5xl font-semibold leading-tight tracking-tight">
            Good projects move forward, one milestone at a time.
          </h1>
          <p className="mt-5 max-w-lg text-lg leading-8 text-slate-300">
            Keep proposals, progress updates, supervisor feedback, and deadlines
            together in one clear place.
          </p>
        </div>
        <p className="relative text-sm text-slate-400">
          Built for students, supervisors, and course administrators.
        </p>
      </section>

      <section className="flex items-center justify-center px-5 py-12">
        <Card className="w-full max-w-md border-0 shadow-none sm:border sm:shadow-sm">
          <CardHeader className="space-y-2">
            <div className="mb-2 grid size-11 place-items-center rounded-xl bg-primary text-primary-foreground lg:hidden">
              <GraduationCap className="size-6" />
            </div>
            <CardTitle className="text-2xl">Sign in to CPSPT</CardTitle>
            <CardDescription>Use the account credentials provided by your administrator.</CardDescription>
          </CardHeader>
          <CardContent>
            <form className="space-y-4" onSubmit={submit}>
              <Field label="Username or email" name="login" autoComplete="username" />
              <Field
                label="Password"
                name="password"
                type="password"
                autoComplete="current-password"
              />
              {error && (
                <p role="alert" className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive">
                  {error}
                </p>
              )}
              <Button className="w-full" disabled={busy} type="submit">
                {busy ? 'Please wait…' : 'Sign in'}
              </Button>
            </form>
            <p className="mt-5 text-center text-xs text-muted-foreground">
              Need access? Ask your course administrator to create an account.
            </p>
          </CardContent>
        </Card>
      </section>
    </main>
  )
}

function PasswordChangeScreen({
  onChangePassword,
}: {
  onChangePassword: (
    currentPassword: string,
    password: string,
    passwordConfirmation: string,
  ) => Promise<void>
}) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setBusy(true)
    setError(null)
    try {
      await onChangePassword(
        String(form.get('current_password')),
        String(form.get('password')),
        String(form.get('password_confirmation')),
      )
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'The password could not be changed.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="grid min-h-screen bg-muted/30 lg:grid-cols-[1fr_0.85fr]">
      <section className="relative hidden flex-col justify-between overflow-hidden bg-slate-950 p-12 text-white lg:flex">
        <div className="absolute -right-32 -top-32 size-96 rounded-full bg-blue-500/20 blur-3xl" />
        <div className="absolute -bottom-48 -left-20 size-[32rem] rounded-full bg-indigo-500/20 blur-3xl" />
        <div className="relative flex items-center gap-3">
          <div className="grid size-11 place-items-center rounded-xl bg-white text-slate-950">
            <GraduationCap className="size-6" />
          </div>
          <div>
            <p className="font-semibold tracking-tight">CPSPT</p>
            <p className="text-xs text-slate-300">Course project workspace</p>
          </div>
        </div>
        <div className="relative max-w-xl">
          <Badge className="mb-6 gap-1.5 border-white/15 bg-white/10 text-white hover:bg-white/10">
            <ShieldCheck className="size-3.5" />
            Account security
          </Badge>
          <h1 className="text-5xl font-semibold leading-tight tracking-tight">
            A secure start to your project workspace.
          </h1>
          <p className="mt-5 max-w-lg text-lg leading-8 text-slate-300">
            Replace your temporary password with one that is yours, then get back to your courses and project milestones.
          </p>
        </div>
        <p className="relative text-sm text-slate-400">
          For students, supervisors, and course administrators.
        </p>
      </section>

      <section className="flex items-center justify-center px-5 py-10 sm:px-8">
        <div className="w-full max-w-lg">
          <div className="mb-8 flex items-center justify-center gap-3 lg:hidden">
            <div className="grid size-11 place-items-center rounded-xl bg-primary text-primary-foreground">
              <GraduationCap className="size-6" />
            </div>
            <div>
              <p className="font-semibold tracking-tight">CPSPT</p>
              <p className="text-xs text-muted-foreground">Course project workspace</p>
            </div>
          </div>
          <Card className="border-0 shadow-none sm:border sm:shadow-sm">
            <CardHeader className="gap-3 px-6 pt-7 sm:px-8 sm:pt-8">
              <div className="grid size-11 place-items-center rounded-xl bg-primary/10 text-primary">
                <ShieldCheck className="size-5" />
              </div>
              <div className="space-y-2">
                <CardTitle className="text-2xl">Set a new password</CardTitle>
                <CardDescription className="leading-6">
                  Your temporary password is ready for one-time use. Create a new password to continue to your workspace.
                </CardDescription>
              </div>
            </CardHeader>
            <CardContent className="px-6 pb-7 sm:px-8 sm:pb-8">
              <form className="space-y-5" onSubmit={submit}>
                <Field label="Temporary password" name="current_password" type="password" autoComplete="current-password" />
                <Field label="New password (at least 8 characters)" name="password" type="password" minLength={8} autoComplete="new-password" />
                <Field label="Confirm new password" name="password_confirmation" type="password" minLength={8} autoComplete="new-password" />
                {error && (
                  <p role="alert" className="rounded-lg border border-destructive/20 bg-destructive/10 p-3 text-sm text-destructive">
                    {error}
                  </p>
                )}
                <Button className="h-10 w-full" disabled={busy} type="submit">
                  {busy ? 'Please wait…' : 'Change password'}
                </Button>
              </form>
              <div className="mt-5 flex items-start gap-2 rounded-lg bg-muted/60 p-3 text-xs leading-5 text-muted-foreground">
                <ShieldCheck className="mt-0.5 size-4 shrink-0" />
                <p>Choose a password with at least 8 characters that you do not use for other accounts.</p>
              </div>
            </CardContent>
          </Card>
        </div>
      </section>
    </main>
  )
}

function Field({
  label,
  name,
  type = 'text',
  ...props
}: React.ComponentProps<typeof Input> & { label: string }) {
  return (
    <div className="space-y-2">
      <Label htmlFor={name}>{label}</Label>
      <Input id={name} name={name} type={type} required {...props} />
    </div>
  )
}

function ProjectCard({
  project,
  role,
  onAction,
  onEdit,
  onDownload,
  onUpdated,
}: {
  project: Project
  role: User['role']
  onAction: (project: Project, action: Exclude<ProjectAction, null>) => void
  onEdit: (project: Project) => void
  onDownload: (id: number, storedPath: string) => void
  onUpdated: () => Promise<void>
}) {
  const canSubmit = role === 'student' && ['pending', 'rejected'].includes(project.status)
  const canEdit = role === 'student' && ['pending', 'rejected'].includes(project.status)
  const canReport = role === 'student'
  const canReview =
    (role === 'supervisor' || role === 'admin') &&
    ['submitted', 'under_review'].includes(project.status)
  const latestSubmission = project.submissions?.[0]
  const latestDocumentPath = latestSubmission?.document_path
  const sourceUrl = latestSubmission?.source_url || project.github_url

  return (
    <Card className="h-full">
      <CardHeader className="pb-3">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <CardDescription>
              {project.course.code} · {project.course.title}
            </CardDescription>
            <CardTitle className="mt-2 text-lg">{project.title}</CardTitle>
          </div>
          <StatusBadge status={project.status} />
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        <p className="line-clamp-2 min-h-10 text-sm text-muted-foreground">
          {project.description}
        </p>
        <div className="space-y-2">
          <div className="flex justify-between text-xs text-muted-foreground">
            <span>Project progress</span>
            <span>{project.completion}%</span>
          </div>
          <Progress value={project.completion} aria-label={`${project.completion}% complete`} />
        </div>
        {project.evaluations?.length ? (
          <div className="space-y-2 rounded-lg bg-muted/60 p-3">
            <p className="text-xs font-medium">Supervisor feedback</p>
            {project.evaluations.slice(0, 2).map((evaluation) => (
              <div key={evaluation.id} className="text-xs text-muted-foreground">
                <p className="line-clamp-2">{evaluation.comments}</p>
                {evaluation.score !== null && <p className="mt-1 font-medium text-foreground">Score: {evaluation.score}</p>}
              </div>
            ))}
          </div>
        ) : null}
        {project.progress_reports?.length ? (
          <div className="space-y-1">
            <p className="text-xs font-medium">Recent progress reports</p>
            {project.progress_reports.slice(0, 2).map((report) => (
              <p key={report.id} className="line-clamp-2 text-xs text-muted-foreground">
                {formatDate(report.report_date)} · {report.percentage}% · {report.notes}
              </p>
            ))}
          </div>
        ) : null}
        {project.status === 'approved'
          && (role !== 'student' || (project.document_requirements?.length ?? 0) > 0) && (
            <ProjectDocumentsPanel project={project} role={role} onUpdated={onUpdated} />
          )}
        <div className="flex flex-wrap items-center gap-2">
          {sourceUrl && (
            <Button asChild size="sm" variant="outline">
              <a href={sourceUrl} target="_blank" rel="noreferrer">
                <GitBranch /> Repository
                <ArrowUpRight />
              </a>
            </Button>
          )}
          {canSubmit && (
            <Button size="sm" onClick={() => onAction(project, 'submit')}>
              Submit work
            </Button>
          )}
          {canEdit && (
            <Button size="sm" variant="outline" onClick={() => onEdit(project)}>
              Edit details
            </Button>
          )}
          {canReport && (
            <Button
              size="sm"
              variant="outline"
              onClick={() => onAction(project, 'report')}
            >
              Update progress
            </Button>
          )}
          {canReview && (
            <Button size="sm" onClick={() => onAction(project, 'review')}>
              Review project
            </Button>
          )}
          {latestSubmission && latestDocumentPath && (
            <Button
              size="sm"
              variant="outline"
              onClick={() => onDownload(latestSubmission.id, latestDocumentPath)}
            >
              <FileText /> Download submission
            </Button>
          )}
        </div>
        <Separator />
        <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
          <span>{project.owner.name}</span>
          <span>Updated {formatDate(project.updated_at)}</span>
        </div>
      </CardContent>
    </Card>
  )
}

function ProjectDocumentsPanel({
  project,
  role,
  onUpdated,
}: {
  project: Project
  role: User['role']
  onUpdated: () => Promise<void>
}) {
  const [dialog, setDialog] = useState<'requirement' | 'submit' | 'review' | null>(null)
  const [selectedRequirement, setSelectedRequirement] = useState<ProjectDocumentRequirement | null>(null)
  const [selectedSubmission, setSelectedSubmission] = useState<ProjectDocumentSubmission | null>(null)
  const [requirementFileType, setRequirementFileType] = useState<ProjectDocumentRequirement['file_type']>('pdf')
  const [reviewDecision, setReviewDecision] = useState<'approved' | 'revision_requested'>('approved')
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const requirements = project.document_requirements ?? []
  const canManage = role === 'admin' || role === 'supervisor'

  async function saveRequirement(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSaving(true)
    setError(null)
    try {
      await apiRequest(`/projects/${project.id}/document-requirements`, {
        method: 'POST',
        body: new FormData(event.currentTarget),
      })
      setDialog(null)
      await onUpdated()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Could not add the required paper.')
    } finally {
      setSaving(false)
    }
  }

  async function submitPaper(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selectedRequirement) return
    setSaving(true)
    setError(null)
    try {
      await apiRequest(`/project-document-requirements/${selectedRequirement.id}/submissions`, {
        method: 'POST',
        body: new FormData(event.currentTarget),
      })
      setDialog(null)
      setSelectedRequirement(null)
      await onUpdated()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Could not upload the paper.')
    } finally {
      setSaving(false)
    }
  }

  async function reviewPaper(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selectedSubmission) return
    setSaving(true)
    setError(null)
    const form = new FormData(event.currentTarget)
    try {
      await apiRequest(`/project-document-submissions/${selectedSubmission.id}/review`, {
        method: 'POST',
        body: {
          status: reviewDecision,
          feedback: String(form.get('feedback') ?? ''),
        },
      })
      setDialog(null)
      setSelectedSubmission(null)
      await onUpdated()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Could not review the paper.')
    } finally {
      setSaving(false)
    }
  }

  async function downloadPaper(path: string, fileName: string) {
    setError(null)
    try {
      await downloadProjectDocumentFile(path, fileName)
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'The paper could not be downloaded.')
    }
  }

  return (
    <section className="space-y-3 rounded-lg border bg-muted/20 p-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <p className="text-sm font-medium">Required papers</p>
          <p className="text-xs text-muted-foreground">
            {requirements.length
              ? `${requirements.length} paper${requirements.length === 1 ? '' : 's'} requested`
              : 'No papers have been requested yet.'}
          </p>
        </div>
        {canManage && (
          <Button size="sm" variant="outline" onClick={() => {
            setError(null)
            setDialog('requirement')
          }}>
            <Plus />
            Add required paper
          </Button>
        )}
      </div>

      {error && (
        <p role="alert" className="rounded-lg bg-destructive/10 p-3 text-xs text-destructive">
          {error}
        </p>
      )}

      {requirements.length > 0 && (
        <ul className="space-y-2">
          {requirements.map((requirement) => {
            const latest = requirement.latest_submission
            const statusLabel = latest?.status === 'revision_requested'
              ? 'Revision requested'
              : latest?.status === 'approved'
                ? 'Approved'
                : latest
                  ? 'Submitted'
                  : 'Not submitted'

            return (
              <li key={requirement.id} className="space-y-2 rounded-md border bg-background p-3">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="min-w-0">
                    <p className="text-sm font-medium">{requirement.title}</p>
                    {requirement.description && (
                      <p className="mt-1 whitespace-pre-wrap text-xs text-muted-foreground">
                        {requirement.description}
                      </p>
                    )}
                    <p className="mt-1 text-xs text-muted-foreground">
                      Required format: {requirement.file_type.toUpperCase()}
                    </p>
                  </div>
                  <Badge
                    variant="outline"
                    className={latest?.status === 'approved'
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                      : latest?.status === 'revision_requested'
                        ? 'border-amber-200 bg-amber-50 text-amber-800'
                        : undefined}
                  >
                    {statusLabel}
                  </Badge>
                </div>
                {latest?.feedback && (
                  <p className="rounded-md bg-muted/60 p-2 text-xs">
                    <span className="font-medium">Supervisor feedback: </span>
                    {latest.feedback}
                  </p>
                )}
                {latest && (
                  <p className="text-xs text-muted-foreground">
                    {latest.file_name} · {formatDate(latest.created_at)}
                  </p>
                )}
                <div className="flex flex-wrap gap-2">
                  {requirement.example_file_name && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => void downloadPaper(
                        `/project-document-requirements/${requirement.id}/example`,
                        requirement.example_file_name!,
                      )}
                    >
                      <FileText />
                      Download example
                    </Button>
                  )}
                  {latest && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => void downloadPaper(
                        `/project-document-submissions/${latest.id}/file`,
                        latest.file_name,
                      )}
                    >
                      <FileText />
                      Download uploaded paper
                    </Button>
                  )}
                  {role === 'student' && (!latest || latest.status === 'revision_requested') && (
                    <Button size="sm" onClick={() => {
                      setSelectedRequirement(requirement)
                      setError(null)
                      setDialog('submit')
                    }}>
                      {latest ? 'Upload revision' : 'Upload paper'}
                    </Button>
                  )}
                  {canManage && latest?.status === 'submitted' && (
                    <Button size="sm" onClick={() => {
                      setSelectedSubmission(latest)
                      setReviewDecision('approved')
                      setError(null)
                      setDialog('review')
                    }}>
                      Review paper
                    </Button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}

      <Dialog open={dialog !== null} onOpenChange={(open) => {
        if (!open) {
          setDialog(null)
          setError(null)
        }
      }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {dialog === 'requirement'
                ? 'Add a required paper'
                : dialog === 'submit'
                  ? `Upload ${selectedRequirement?.title ?? 'paper'}`
                  : 'Review submitted paper'}
            </DialogTitle>
            <DialogDescription>
              {dialog === 'requirement'
                ? 'Tell the student what to provide. An example file is optional.'
                : dialog === 'submit'
                  ? `Upload the requested ${selectedRequirement?.file_type.toUpperCase() ?? ''} file (up to 10 MB).`
                  : 'Approve the paper or request a revision with feedback.'}
            </DialogDescription>
          </DialogHeader>

          {dialog === 'requirement' && (
            <form className="space-y-4" onSubmit={saveRequirement}>
              <Field label="Paper name" name="title" maxLength={255} />
              <div className="space-y-2">
                <Label htmlFor="document_requirement_description">Instructions</Label>
                <Textarea id="document_requirement_description" name="description" maxLength={5000} />
              </div>
              <div className="space-y-2">
                <Label htmlFor="document_requirement_file_type">Required file type</Label>
                <select
                  id="document_requirement_file_type"
                  name="file_type"
                  value={requirementFileType}
                  onChange={(event) => setRequirementFileType(event.currentTarget.value as ProjectDocumentRequirement['file_type'])}
                  className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                  required
                >
                  <option value="pdf">PDF</option>
                  <option value="doc">DOC</option>
                  <option value="docx">DOCX</option>
                  <option value="zip">ZIP</option>
                  <option value="txt">TXT</option>
                </select>
              </div>
              <div className="space-y-2">
                <Label htmlFor="document_requirement_example">Example or format file (optional)</Label>
                <Input
                  id="document_requirement_example"
                  name="example_file"
                  type="file"
                  accept={`.${requirementFileType}`}
                />
              </div>
              {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
              <Button className="w-full" disabled={saving} type="submit">
                {saving ? 'Saving…' : 'Add required paper'}
              </Button>
            </form>
          )}

          {dialog === 'submit' && (
            <form className="space-y-4" onSubmit={submitPaper}>
              <div className="space-y-2">
                <Label htmlFor="required_paper_document">Paper file</Label>
                <Input
                  id="required_paper_document"
                  name="document"
                  type="file"
                  accept={selectedRequirement ? `.${selectedRequirement.file_type}` : undefined}
                  required
                />
              </div>
              {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
              <Button className="w-full" disabled={saving} type="submit">
                {saving ? 'Uploading…' : 'Submit paper'}
              </Button>
            </form>
          )}

          {dialog === 'review' && (
            <form className="space-y-4" onSubmit={reviewPaper}>
              <div className="space-y-2">
                <Label htmlFor="paper_review_decision">Decision</Label>
                <select
                  id="paper_review_decision"
                  value={reviewDecision}
                  onChange={(event) => setReviewDecision(event.currentTarget.value as 'approved' | 'revision_requested')}
                  className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                >
                  <option value="approved">Approve paper</option>
                  <option value="revision_requested">Request revision</option>
                </select>
              </div>
              <div className="space-y-2">
                <Label htmlFor="paper_review_feedback">
                  Feedback{reviewDecision === 'revision_requested' ? ' (required)' : ' (optional)'}
                </Label>
                <Textarea
                  id="paper_review_feedback"
                  name="feedback"
                  maxLength={5000}
                  required={reviewDecision === 'revision_requested'}
                />
              </div>
              {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
              <Button className="w-full" disabled={saving} type="submit">
                {saving ? 'Saving…' : 'Save review'}
              </Button>
            </form>
          )}
        </DialogContent>
      </Dialog>
    </section>
  )
}

function SummaryCard({
  title,
  value,
  detail,
  icon: Icon,
}: {
  title: string
  value: number | string
  detail: string
  icon: typeof Activity
}) {
  return (
    <Card>
      <CardContent className="flex items-start justify-between p-5">
        <div>
          <p className="text-sm font-medium text-muted-foreground">{title}</p>
          <p className="mt-2 text-3xl font-semibold tracking-tight">{value}</p>
          <p className="mt-1 text-xs text-muted-foreground">{detail}</p>
        </div>
        <div className="grid size-10 place-items-center rounded-lg bg-muted text-muted-foreground">
          <Icon className="size-5" />
        </div>
      </CardContent>
    </Card>
  )
}

export default function App() {
  const [user, setUser] = useState<User | null>(null)
  const [token, setToken] = useState(() => sessionStorage.getItem(tokenKey))
  const [authBusy, setAuthBusy] = useState(false)
  const [authError, setAuthError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const [page, setPage] = useState<Page>('overview')
  const [workspaceLoading, setWorkspaceLoading] = useState(() => Boolean(sessionStorage.getItem(tokenKey)))
  const [dashboard, setDashboard] = useState<DashboardData | null>(null)
  const [projects, setProjects] = useState<Project[]>([])
  const [courses, setCourses] = useState<Course[]>([])
  const [deadlines, setDeadlines] = useState<Deadline[]>([])
  const [staffUsers, setStaffUsers] = useState<User[]>([])
  const [userRoleFilter, setUserRoleFilter] = useState<'all' | 'student' | 'supervisor'>('all')
  const [userSearch, setUserSearch] = useState('')
  const [accountDialogOpen, setAccountDialogOpen] = useState(false)
  const [passwordDialogOpen, setPasswordDialogOpen] = useState(false)
  const [passwordChangeError, setPasswordChangeError] = useState<string | null>(null)
  const [passwordSaving, setPasswordSaving] = useState(false)
  const [passwordResetUser, setPasswordResetUser] = useState<User | null>(null)
  const [temporaryPassword, setTemporaryPassword] = useState<string | null>(null)
  const [passwordResetError, setPasswordResetError] = useState<string | null>(null)
  const [passwordResetBusy, setPasswordResetBusy] = useState(false)
  const [newAccountRole, setNewAccountRole] = useState<'student' | 'supervisor'>('student')
  const [projectDialogOpen, setProjectDialogOpen] = useState(false)
  const [projectFormError, setProjectFormError] = useState<string | null>(null)
  const [editingProject, setEditingProject] = useState<Project | null>(null)
  const [courseDialogOpen, setCourseDialogOpen] = useState(false)
  const [editingCourse, setEditingCourse] = useState<Course | null>(null)
  const [deadlineDialogOpen, setDeadlineDialogOpen] = useState(false)
  const [editingDeadline, setEditingDeadline] = useState<Deadline | null>(null)
  const [deadlineTargetType, setDeadlineTargetType] = useState<'course' | 'project'>('course')
  const [assignmentDialogOpen, setAssignmentDialogOpen] = useState(false)
  const [assignmentSearch, setAssignmentSearch] = useState('')
  const [assignmentRoleFilter, setAssignmentRoleFilter] = useState<'all' | 'student' | 'supervisor'>('all')
  const [selectedMemberIds, setSelectedMemberIds] = useState<number[]>([])
  const [studentRosterCourse, setStudentRosterCourse] = useState<Course | null>(null)
  const [studentRosterSearch, setStudentRosterSearch] = useState('')
  const [projectAction, setProjectAction] = useState<ProjectAction>(null)
  const [selectedProject, setSelectedProject] = useState<Project | null>(null)
  const [reviewStatus, setReviewStatus] = useState<ProjectStatus>('under_review')
  const [selectedCourse, setSelectedCourse] = useState<Course | null>(null)
  const [saving, setSaving] = useState(false)
  const userSearchTerm = userSearch.trim().toLowerCase()
  const visibleStaffUsers = staffUsers.filter((item) =>
    item.role !== 'admin'
    && (userRoleFilter === 'all' || item.role === userRoleFilter)
    && [
      item.name,
      item.username,
      item.role,
      item.student_id,
      item.department,
      item.section,
      item.intake,
      item.designation,
    ].filter(Boolean).join(' ').toLowerCase().includes(userSearchTerm),
  )
  const assignedCourseMemberIds = new Set([
    ...(selectedCourse?.students ?? []).map((item) => item.id),
    ...(selectedCourse?.supervisors ?? []).map((item) => item.id),
  ])
  const availableCourseMembers = staffUsers.filter((item) =>
    item.role !== 'admin' && !assignedCourseMemberIds.has(item.id),
  )
  const searchTerm = assignmentSearch.trim().toLowerCase()
  const assignmentCandidates = availableCourseMembers.filter((item) => {
    if (assignmentRoleFilter !== 'all' && item.role !== assignmentRoleFilter) {
      return false
    }

    return [
      item.name,
      item.username,
      item.student_id,
      item.department,
      item.section,
      item.intake,
    ].filter(Boolean).join(' ').toLowerCase().includes(searchTerm)
  })
  const studentRosterEntries = [...(studentRosterCourse?.students ?? [])]
    .filter((student) => [
      student.name,
      student.username,
      student.student_id,
      student.department,
      student.section,
      student.intake,
    ].filter(Boolean).join(' ').toLowerCase().includes(studentRosterSearch.trim().toLowerCase()))
    .sort((left, right) => left.name.localeCompare(right.name))

  useEffect(() => {
    if (!token) {
      return
    }

    let active = true
    api.me()
      .then(({ user: currentUser }) => {
        if (active) setUser(currentUser)
      })
      .catch(() => {
        sessionStorage.removeItem(tokenKey)
        if (active) {
          setToken(null)
          setAuthError('Your session expired. Please sign in again.')
        }
      })

    return () => {
      active = false
    }
  }, [token])

  const loadWorkspace = useCallback(async () => {
    if (!user || user.must_change_password) return
    setWorkspaceLoading(true)
    try {
      const [dashboardData, projectData, courseData, deadlineData] =
        await Promise.all([
          api.dashboard(),
          api.projects(),
          api.courses(),
          api.deadlines(),
        ])
      setDashboard(dashboardData)
      setProjects(projectData.projects)
      setCourses(courseData.courses)
      setDeadlines(deadlineData.deadlines)
      if (user.role === 'admin') {
        const users = await api.users()
        setStaffUsers(users.users)
      }
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not load workspace data.')
    } finally {
      setWorkspaceLoading(false)
    }
  }, [user])

  useEffect(() => {
    void Promise.resolve().then(loadWorkspace)
  }, [loadWorkspace])

  async function authenticate(action: () => Promise<{ token: string; user: User }>) {
    setAuthBusy(true)
    setAuthError(null)
    try {
      const result = await action()
      sessionStorage.setItem(tokenKey, result.token)
      setWorkspaceLoading(true)
      setToken(result.token)
      setUser(result.user)
    } catch (error) {
      setAuthError(error instanceof Error ? error.message : 'Unable to authenticate.')
    } finally {
      setAuthBusy(false)
    }
  }

  async function logout() {
    try {
      await api.logout()
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not revoke the current session.')
    } finally {
      sessionStorage.removeItem(tokenKey)
      setToken(null)
      setUser(null)
      setDashboard(null)
    }
  }

  async function runAction(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selectedProject || !projectAction) return
    setSaving(true)
    setNotice(null)
    const form = new FormData(event.currentTarget)

    try {
      if (projectAction === 'submit') {
        await apiRequest(`/projects/${selectedProject.id}/submissions`, {
          method: 'POST',
          body: form,
        })
      } else if (projectAction === 'report') {
        await apiRequest(`/projects/${selectedProject.id}/reports`, {
          method: 'POST',
          body: {
            percentage: Number(form.get('percentage')),
            notes: String(form.get('notes')),
            report_date: String(form.get('report_date')),
          },
        })
      } else {
        await apiRequest(`/projects/${selectedProject.id}/review`, {
          method: 'POST',
          body: {
            status: reviewStatus,
            comments: String(form.get('comments')),
            score: form.get('score') ? Number(form.get('score')) : undefined,
          },
        })
      }
      setProjectAction(null)
      setSelectedProject(null)
      setNotice('Project update saved.')
      await loadWorkspace()
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not save project update.')
    } finally {
      setSaving(false)
    }
  }

  async function changePassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    setPasswordSaving(true)
    setPasswordChangeError(null)

    try {
      await api.changePassword(
        String(values.get('current_password')),
        String(values.get('password')),
        String(values.get('password_confirmation')),
      )
      form.reset()
      setPasswordDialogOpen(false)
      setNotice('Password changed successfully.')
    } catch (error) {
      setPasswordChangeError(error instanceof Error ? error.message : 'The password could not be changed.')
    } finally {
      setPasswordSaving(false)
    }
  }

  async function resetUserPassword() {
    if (!passwordResetUser) return

    setPasswordResetBusy(true)
    setPasswordResetError(null)
    try {
      const result = await apiRequest<{ temporary_password: string }>(
        `/users/${passwordResetUser.id}/reset-password`,
        { method: 'POST' },
      )
      setTemporaryPassword(result.temporary_password)
      await loadWorkspace()
    } catch (error) {
      setPasswordResetError(error instanceof Error ? error.message : 'The password could not be reset.')
    } finally {
      setPasswordResetBusy(false)
    }
  }

  async function createProject(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setSaving(true)
    setProjectFormError(null)
    try {
      await apiRequest(editingProject ? `/projects/${editingProject.id}` : '/projects', {
        method: editingProject ? 'PUT' : 'POST',
        body: {
          course_id: Number(form.get('course_id')),
          title: String(form.get('title')),
          description: String(form.get('description')),
          github_url: form.get('github_url') || null,
        },
      })
      setProjectDialogOpen(false)
      setEditingProject(null)
      setNotice(editingProject ? 'Project details updated.' : 'Project created.')
      await loadWorkspace()
    } catch (error) {
      const message = error instanceof Error ? error.message : 'Could not create project.'
      setProjectFormError(message.toLowerCase().includes('github url')
        ? 'Enter a valid GitHub repository URL, such as https://github.com/owner/repository, or leave it blank.'
        : message)
    } finally {
      setSaving(false)
    }
  }

  async function createCourse(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setSaving(true)
    try {
      await apiRequest(editingCourse ? `/courses/${editingCourse.id}` : '/courses', {
        method: editingCourse ? 'PUT' : 'POST',
        body: {
          code: String(form.get('code')),
          title: String(form.get('title')),
          section: String(form.get('section')) || null,
          description: String(form.get('description')) || null,
        },
      })
      setCourseDialogOpen(false)
      setEditingCourse(null)
      setNotice(editingCourse ? 'Course updated.' : 'Course created.')
      await loadWorkspace()
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not create course.')
    } finally {
      setSaving(false)
    }
  }

  async function assignMembers(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!selectedCourse || selectedMemberIds.length === 0) return
    setSaving(true)
    try {
      const { assigned_count: assignedCount } = await apiRequest<{ assigned_count: number }>(`/courses/${selectedCourse.id}/members`, {
        method: 'PUT',
        body: { user_ids: selectedMemberIds },
      })
      setAssignmentDialogOpen(false)
      setSelectedMemberIds([])
      setNotice(`${assignedCount} course member${assignedCount === 1 ? '' : 's'} added.`)
      await loadWorkspace()
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not assign course members.')
    } finally {
      setSaving(false)
    }
  }

  async function createAccount(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const account = {
      name: String(form.get('name')),
      username: String(form.get('username')),
      email: String(form.get('email')),
      password: String(form.get('password')),
      password_confirmation: String(form.get('password_confirmation')),
      role: newAccountRole,
      ...(newAccountRole === 'student' && {
        student_id: String(form.get('student_id')),
        department: String(form.get('department')),
        section: String(form.get('section')),
        intake: String(form.get('intake')),
      }),
    }
    setSaving(true)
    try {
      await apiRequest('/users', { method: 'POST', body: account })
      setAccountDialogOpen(false)
      setNotice('Account created. Share the sign-in credentials securely.')
      await loadWorkspace()
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not create account.')
    } finally {
      setSaving(false)
    }
  }

  async function createDeadline(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const targetType = String(form.get('target_type'))
    setSaving(true)
    try {
      await apiRequest(editingDeadline ? `/deadlines/${editingDeadline.id}` : '/deadlines', {
        method: editingDeadline ? 'PUT' : 'POST',
        body: editingDeadline ? {
          title: String(form.get('title')),
          due_at: String(form.get('due_at')),
        } : {
          title: String(form.get('title')),
          due_at: String(form.get('due_at')),
          [targetType === 'course' ? 'course_id' : 'project_id']: Number(form.get('target_id')),
        },
      })
      setDeadlineDialogOpen(false)
      setEditingDeadline(null)
      setNotice(editingDeadline ? 'Deadline updated.' : 'Deadline created.')
      await loadWorkspace()
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'Could not create deadline.')
    } finally {
      setSaving(false)
    }
  }

  async function saveSubmissionDownload(id: number, storedPath: string) {
    try {
      await downloadSubmission(id, storedPath)
    } catch (error) {
      setNotice(error instanceof Error ? error.message : 'The submission could not be downloaded.')
    }
  }

  function editDeadline(deadline: Deadline) {
    setEditingDeadline(deadline)
    setDeadlineTargetType(deadline.course ? 'course' : 'project')
    setDeadlineDialogOpen(true)
  }

  const summary = dashboard?.summary
  const visibleProjects = useMemo(() => projects, [projects])

  if (!user) {
    if (token && workspaceLoading) {
      return (
        <main className="mx-auto flex min-h-screen max-w-5xl flex-col gap-5 p-8">
          <Skeleton className="h-10 w-48" />
          <Skeleton className="h-56 w-full" />
        </main>
      )
    }

    return (
      <AuthScreen
        busy={authBusy}
        error={authError}
        onLogin={(login, password) =>
          authenticate(() => api.login(login, password))
        }
      />
    )
  }

  if (user.must_change_password) {
    return (
      <PasswordChangeScreen
        onChangePassword={async (currentPassword, password, passwordConfirmation) => {
          const result = await api.changePassword(currentPassword, password, passwordConfirmation)
          setUser(result.user)
        }}
      />
    )
  }

  const roleLabel = {
    student: 'Student workspace',
    supervisor: 'Supervisor workspace',
    admin: 'Administrator workspace',
  }[user.role]
  const canManage = user.role !== 'student'
  const visibleNavigation = user.role === 'admin'
    ? navigation
    : navigation.filter((item) => item.id !== 'users')

  return (
    <div className="min-h-screen bg-muted/30">
      <aside className="fixed inset-y-0 left-0 z-20 hidden w-64 flex-col border-r bg-background px-4 py-6 lg:flex">
        <a href="#" className="flex items-center gap-3 px-2">
          <div className="grid size-10 place-items-center rounded-xl bg-primary text-primary-foreground">
            <GraduationCap className="size-5" />
          </div>
          <div>
            <p className="font-semibold tracking-tight">CPSPT</p>
            <p className="text-xs text-muted-foreground">Project tracker</p>
          </div>
        </a>
        <div className="mt-10 space-y-1">
          <p className="px-3 pb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">
            Workspace
          </p>
          {visibleNavigation.map(({ id, label, icon: Icon }) => (
            <button
              key={id}
              onClick={() => setPage(id)}
              className={`flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium transition-colors ${page === id ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
            >
              <Icon className="size-4" />
              {label}
              {id === 'projects' && projects.length > 0 && (
                <span className="ml-auto text-xs opacity-70">{projects.length}</span>
              )}
            </button>
          ))}
        </div>
      </aside>

      <div className="lg:pl-64">
        <header className="sticky top-0 z-10 flex min-h-16 items-center justify-between border-b bg-background/95 px-4 backdrop-blur sm:px-8">
          <div className="flex items-center gap-3">
            <div className="grid size-9 place-items-center rounded-lg bg-primary text-primary-foreground lg:hidden">
              <GraduationCap className="size-5" />
            </div>
            <div>
              <p className="text-sm font-semibold">{roleLabel}</p>
              <p className="hidden text-xs text-muted-foreground sm:block">
                Course Project Submission &amp; Progress Tracker
              </p>
            </div>
          </div>
          <div className="flex items-center gap-3">
            <button
              type="button"
              aria-label="Open profile"
              onClick={() => setPage('profile')}
              className="flex items-center gap-3 rounded-lg px-2 py-1 text-right transition-colors hover:bg-muted"
            >
              <span className="hidden sm:block">
                <span className="block text-sm font-medium">{user.name}</span>
                <span className="block text-xs text-muted-foreground">
                  {user.role === 'student' ? studentDetails(user) : user.role}
                </span>
              </span>
              <Avatar className="size-9">
                <AvatarFallback>{initials(user.name)}</AvatarFallback>
              </Avatar>
            </button>
            <Button
              aria-label="Sign out"
              onClick={() => void logout()}
              size="icon"
              variant="ghost"
            >
              <LogOut />
            </Button>
          </div>
        </header>

        <nav className="flex gap-1 overflow-x-auto border-b bg-background px-4 py-2 lg:hidden">
          {visibleNavigation.map(({ id, label, icon: Icon }) => (
            <Button
              key={id}
              size="sm"
              variant={page === id ? 'secondary' : 'ghost'}
              onClick={() => setPage(id)}
            >
              <Icon />
              {label}
            </Button>
          ))}
        </nav>

        <main className="mx-auto max-w-7xl space-y-6 p-4 sm:p-8">
          {notice && (
            <div
              role="status"
              className="flex items-center justify-between rounded-lg border bg-background px-4 py-3 text-sm"
            >
              {notice}
              <Button aria-label="Dismiss message" size="icon-xs" variant="ghost" onClick={() => setNotice(null)}>
                ×
              </Button>
            </div>
          )}

          {page === 'profile' && (
            <>
              <PageHeading
                eyebrow="Account"
                title="Profile"
                description="View your account details and manage your password."
              />
              <div className="grid gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(280px,0.7fr)]">
                <Card>
                  <CardHeader>
                    <div className="flex items-center gap-4">
                      <Avatar className="size-14">
                        <AvatarImage alt="" src={user.avatar_url ?? undefined} />
                        <AvatarFallback>{initials(user.name)}</AvatarFallback>
                      </Avatar>
                      <div className="min-w-0">
                        <CardTitle className="truncate text-xl">{user.name}</CardTitle>
                        <CardDescription className="mt-1">@{user.username}</CardDescription>
                      </div>
                      <Badge variant="secondary" className="ml-auto capitalize">{user.role}</Badge>
                    </div>
                  </CardHeader>
                  <CardContent className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                    <div>
                      <p className="text-xs text-muted-foreground">Email</p>
                      <p className="mt-1 break-all text-sm font-medium">{user.email || 'Not provided'}</p>
                    </div>
                    {user.role === 'student' && (
                      <>
                        <div>
                          <p className="text-xs text-muted-foreground">Student ID</p>
                          <p className="mt-1 text-sm font-medium">{user.student_id || 'Not provided'}</p>
                        </div>
                        <div>
                          <p className="text-xs text-muted-foreground">Department</p>
                          <p className="mt-1 text-sm font-medium">{user.department || 'Not provided'}</p>
                        </div>
                        <div>
                          <p className="text-xs text-muted-foreground">Section</p>
                          <p className="mt-1 text-sm font-medium">{user.section || 'Not provided'}</p>
                        </div>
                        <div>
                          <p className="text-xs text-muted-foreground">Intake</p>
                          <p className="mt-1 text-sm font-medium">{user.intake || 'Not provided'}</p>
                        </div>
                      </>
                    )}
                    {user.role === 'supervisor' && (
                      <>
                        <div>
                          <p className="text-xs text-muted-foreground">Department</p>
                          <p className="mt-1 text-sm font-medium">{user.department || 'Not provided'}</p>
                        </div>
                        <div>
                          <p className="text-xs text-muted-foreground">Designation</p>
                          <p className="mt-1 text-sm font-medium">{user.designation || 'Not provided'}</p>
                        </div>
                      </>
                    )}
                  </CardContent>
                </Card>
                <Card>
                  <CardHeader>
                    <div className="grid size-10 place-items-center rounded-lg bg-primary/10 text-primary">
                      <ShieldCheck className="size-5" />
                    </div>
                    <CardTitle>Account security</CardTitle>
                    <CardDescription>Update your password to keep your account secure.</CardDescription>
                  </CardHeader>
                  <CardContent>
                    <Button onClick={() => {
                      setPasswordChangeError(null)
                      setPasswordDialogOpen(true)
                    }}>
                      <KeyRound />
                      Change password
                    </Button>
                  </CardContent>
                </Card>
              </div>
            </>
          )}

          {page === 'overview' && (
            <>
              <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                  <p className="text-sm text-muted-foreground">Your workspace</p>
                  <h1 className="mt-1 text-3xl font-semibold tracking-tight">
                    Welcome back, {user.name.split(' ')[0]}
                  </h1>
                  <p className="mt-2 text-sm text-muted-foreground">
                    Here’s what’s happening with your projects today.
                  </p>
                  {user.role === 'student' && (
                    <p className="mt-2 text-xs text-muted-foreground">{studentDetails(user)}</p>
                  )}
                </div>
                {user.role === 'student' && (
                  <Button onClick={() => {
                    setEditingProject(null)
                    setProjectDialogOpen(true)
                  }}>
                    <Plus />
                    New project
                  </Button>
                )}
              </div>
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <SummaryCard title="Projects" value={summary?.projects ?? 0} detail="In your workspace" icon={ClipboardList} />
                <SummaryCard title="In review" value={summary?.under_review ?? 0} detail="Awaiting feedback" icon={Activity} />
                <SummaryCard title="Approved" value={summary?.approved ?? 0} detail="Completed review" icon={CheckCircle2} />
                <SummaryCard title="Avg. progress" value={`${summary?.average_completion ?? 0}%`} detail="Across visible projects" icon={GraduationCap} />
              </div>
              <div className="grid gap-6 xl:grid-cols-[1.5fr_1fr]">
                <section className="space-y-4">
                  <div className="flex items-center justify-between">
                    <div>
                      <h2 className="text-lg font-semibold">Recent projects</h2>
                      <p className="text-sm text-muted-foreground">Latest activity across your workspace.</p>
                    </div>
                    <Button variant="ghost" onClick={() => setPage('projects')}>All projects</Button>
                  </div>
                  {workspaceLoading ? (
                    <Skeleton className="h-72 w-full" />
                  ) : dashboard?.projects.length ? (
                    <div className="grid gap-4 md:grid-cols-2">
                      {dashboard.projects.slice(0, 4).map((project) => (
                        <ProjectCard key={project.id} project={project} role={user.role} onUpdated={loadWorkspace} onEdit={(item) => {
                          setEditingProject(item)
                          setProjectDialogOpen(true)
                        }} onDownload={(id, path) => void saveSubmissionDownload(id, path)} onAction={(item, action) => {
                          setSelectedProject(item)
                          setProjectAction(action)
                          if (action === 'review') setReviewStatus(item.status === 'submitted' ? 'under_review' : 'approved')
                        }} />
                      ))}
                    </div>
                  ) : (
                    <EmptyState title="No projects yet" description="Create a project to start tracking your work." />
                  )}
                </section>
                <section className="space-y-4">
                  <div>
                    <h2 className="text-lg font-semibold">Upcoming deadlines</h2>
                    <p className="text-sm text-muted-foreground">Stay ahead of your next milestone.</p>
                  </div>
                  <DeadlineList
                    deadlines={dashboard?.deadlines ?? []}
                    canManage={canManage}
                    onEdit={editDeadline}
                  />
                  <Card>
                    <CardContent className="flex items-start gap-3 p-5">
                      <div className="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700">
                        <FileText className="size-4" />
                      </div>
                      <div>
                        <p className="text-sm font-medium">Keep your progress current</p>
                        <p className="mt-1 text-xs leading-5 text-muted-foreground">
                          Add dated reports so supervisors can follow your project milestones.
                        </p>
                      </div>
                    </CardContent>
                  </Card>
                </section>
              </div>
            </>
          )}

          {page === 'projects' && (
            <>
              <PageHeading
                eyebrow="Project workspace"
                title="Projects"
                description="Track submissions, progress, and supervisor feedback."
                action={user.role === 'student' ? (
                  <Button onClick={() => {
                    setEditingProject(null)
                    setProjectDialogOpen(true)
                  }}><Plus /> New project</Button>
                ) : undefined}
              />
              {workspaceLoading ? (
                <Skeleton className="h-80 w-full" />
              ) : visibleProjects.length ? (
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                  {visibleProjects.map((project) => (
                    <ProjectCard key={project.id} project={project} role={user.role} onUpdated={loadWorkspace} onEdit={(item) => {
                      setEditingProject(item)
                      setProjectDialogOpen(true)
                    }} onDownload={(id, path) => void saveSubmissionDownload(id, path)} onAction={(item, action) => {
                      setSelectedProject(item)
                      setProjectAction(action)
                      if (action === 'review') setReviewStatus(item.status === 'submitted' ? 'under_review' : 'approved')
                    }} />
                  ))}
                </div>
              ) : (
                <EmptyState title="No projects to show" description="Projects will appear here when they are created or assigned to you." />
              )}
            </>
          )}

          {page === 'courses' && (
            <>
              <PageHeading
                eyebrow="Course directory"
                title="Courses"
                description="View enrolled students, assigned supervisors, and course activity."
                action={user.role === 'admin' ? <Button onClick={() => {
                  setEditingCourse(null)
                  setCourseDialogOpen(true)
                }}><Plus /> Add course</Button> : undefined}
              />
              {workspaceLoading ? (
                <Skeleton className="h-80 w-full" />
              ) : courses.length ? (
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                  {courses.map((course) => (
                    <Card key={course.id}>
                      <CardHeader>
                        <div className="flex items-start justify-between gap-2">
                          <div>
                            <CardDescription>{course.code}{course.section ? ` · Section ${course.section}` : ''}</CardDescription>
                            <CardTitle className="mt-2 text-lg">{course.title}</CardTitle>
                          </div>
                          <Badge variant="secondary">{course.projects_count ?? 0} projects</Badge>
                        </div>
                      </CardHeader>
                      <CardContent className="space-y-4">
                        {course.description && <p className="text-sm text-muted-foreground">{course.description}</p>}
                        <CourseStudentRoster
                          students={course.students ?? []}
                          onViewAll={() => {
                            setStudentRosterSearch('')
                            setStudentRosterCourse(course)
                          }}
                        />
                        <div className="space-y-2 text-sm">
                          <div className="flex items-center justify-between">
                            <p className="flex items-center gap-2 font-medium">
                              <ShieldCheck className="size-4 text-muted-foreground" />
                              Supervisors
                            </p>
                            <Badge variant="outline">{course.supervisors?.length ?? 0}</Badge>
                          </div>
                          {course.supervisors?.length ? (
                            <ul className="space-y-2">
                              {course.supervisors.map((supervisor) => (
                                <li key={supervisor.id} className="flex min-w-0 items-center gap-3">
                                  <Avatar className="size-8 shrink-0">
                                    <AvatarImage alt="" src={supervisor.avatar_url ?? undefined} />
                                    <AvatarFallback>{initials(supervisor.name)}</AvatarFallback>
                                  </Avatar>
                                  <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium">{supervisor.name}</p>
                                    <p className="truncate text-xs text-muted-foreground">
                                      {[supervisor.designation, supervisor.department].filter(Boolean).join(' · ') || `@${supervisor.username}`}
                                    </p>
                                  </div>
                                </li>
                              ))}
                            </ul>
                          ) : (
                            <p className="text-muted-foreground">No supervisors assigned</p>
                          )}
                        </div>
                        {user.role === 'admin' && (
                          <div className="grid gap-2 border-t pt-4 sm:grid-cols-2">
                            <Button
                              className="w-full justify-center"
                              variant="outline"
                              onClick={() => {
                                setEditingCourse(course)
                                setCourseDialogOpen(true)
                              }}
                            >
                              <Pencil /> Edit course
                            </Button>
                            <Button
                              className="w-full justify-center"
                              onClick={() => {
                                setSelectedCourse(course)
                                setAssignmentSearch('')
                                setAssignmentRoleFilter('all')
                                setSelectedMemberIds([])
                                setAssignmentDialogOpen(true)
                              }}
                            >
                              <Users /> Add members
                            </Button>
                          </div>
                        )}
                      </CardContent>
                    </Card>
                  ))}
                </div>
              ) : (
                <EmptyState title="No courses yet" description="Course enrollments will appear here." />
              )}
            </>
          )}

          {page === 'deadlines' && (
            <>
              <PageHeading
                eyebrow="Milestones"
                title="Deadlines"
                description="See course and project due dates in one place."
                action={canManage ? <Button onClick={() => {
                  setEditingDeadline(null)
                  setDeadlineTargetType('course')
                  setDeadlineDialogOpen(true)
                }}><Plus /> Add deadline</Button> : undefined}
              />
              {workspaceLoading ? (
                <Skeleton className="h-80 w-full" />
              ) : deadlines.length ? (
                <DeadlineList deadlines={deadlines} expanded canManage={canManage} onEdit={editDeadline} />
              ) : (
                <EmptyState title="No deadlines scheduled" description="New course or project due dates will show up here." />
              )}
            </>
          )}

          {page === 'users' && user.role === 'admin' && (
            <>
              <PageHeading
                eyebrow="Account administration"
                title="Users"
                description="Create student and supervisor accounts, then assign them to courses."
                action={<Button onClick={() => {
                  setNewAccountRole('student')
                  setAccountDialogOpen(true)
                }}><Plus /> Add account</Button>}
              />
              {workspaceLoading ? (
                <Skeleton className="h-80 w-full" />
              ) : staffUsers.some((item) => item.role !== 'admin') ? (
                <>
                  <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                      <Label htmlFor="user-role-filter" className="text-sm text-muted-foreground">Filter by role</Label>
                      <select
                        id="user-role-filter"
                        value={userRoleFilter}
                        onChange={(event) => {
                          const value = event.currentTarget.value
                          if (value === 'all' || value === 'student' || value === 'supervisor') {
                            setUserRoleFilter(value)
                          }
                        }}
                        className="h-9 w-44 rounded-md border bg-background px-3 text-sm"
                      >
                        <option value="all">All roles</option>
                        <option value="student">Students</option>
                        <option value="supervisor">Supervisors</option>
                      </select>
                    </div>
                    <div className="w-full sm:max-w-sm">
                      <Label htmlFor="user-search" className="sr-only">Search users</Label>
                      <Input
                        id="user-search"
                        type="search"
                        placeholder="Search name, username, student ID…"
                        value={userSearch}
                        onChange={(event) => setUserSearch(event.currentTarget.value)}
                      />
                    </div>
                  </div>
                  {visibleStaffUsers.length ? (
                    <div className="rounded-xl border bg-card">
                      <Table className="min-w-[900px]">
                        <TableHeader>
                          <TableRow className="bg-muted/40 hover:bg-muted/40">
                            <TableHead>Account</TableHead>
                            <TableHead>Username</TableHead>
                            <TableHead>Role</TableHead>
                            <TableHead>Student ID</TableHead>
                            <TableHead>Department</TableHead>
                            <TableHead>Section</TableHead>
                            <TableHead>Intake</TableHead>
                            <TableHead>Designation</TableHead>
                            <TableHead className="text-right">Actions</TableHead>
                          </TableRow>
                        </TableHeader>
                        <TableBody>
                          {visibleStaffUsers.map((item) => (
                            <TableRow key={item.id}>
                              <TableCell>
                                <div className="flex min-w-48 items-center gap-3">
                                  <Avatar className="size-9">
                                    <AvatarImage alt="" src={item.avatar_url ?? undefined} />
                                    <AvatarFallback>{initials(item.name)}</AvatarFallback>
                                  </Avatar>
                                  <span className="font-medium">{item.name}</span>
                                </div>
                              </TableCell>
                              <TableCell className="text-muted-foreground">@{item.username}</TableCell>
                              <TableCell><Badge variant="secondary">{item.role}</Badge></TableCell>
                              <TableCell>{item.student_id ?? '—'}</TableCell>
                              <TableCell>{item.department ?? '—'}</TableCell>
                              <TableCell>{item.section ?? '—'}</TableCell>
                              <TableCell>{item.intake ?? '—'}</TableCell>
                              <TableCell>{item.designation ?? '—'}</TableCell>
                              <TableCell className="text-right">
                                <Button
                                  size="sm"
                                  variant="outline"
                                  onClick={() => {
                                    setTemporaryPassword(null)
                                    setPasswordResetError(null)
                                    setPasswordResetUser(item)
                                  }}
                                >
                                  <KeyRound />
                                  Reset password
                                </Button>
                              </TableCell>
                            </TableRow>
                          ))}
                        </TableBody>
                      </Table>
                    </div>
                  ) : (
                    <EmptyState
                      title={userSearchTerm ? 'No matching users' : `No ${userRoleFilter} accounts`}
                      description={userSearchTerm
                        ? 'Try another name, username, student ID, department, section, intake, or designation.'
                        : 'Choose another role filter to see more accounts.'}
                    />
                  )}
                </>
              ) : (
                <EmptyState title="No accounts yet" description="Create student or supervisor accounts to get started." />
              )}
            </>
          )}
        </main>
      </div>

      <Dialog open={passwordResetUser !== null} onOpenChange={(open) => {
        if (!open) {
          setPasswordResetUser(null)
          setTemporaryPassword(null)
          setPasswordResetError(null)
        }
      }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {temporaryPassword ? 'Temporary password ready' : `Reset password for ${passwordResetUser?.name ?? 'user'}?`}
            </DialogTitle>
            <DialogDescription>
              {temporaryPassword
                ? 'Share this temporary password with the user through a secure channel. It will only be shown here once.'
                : 'This will sign out the user from existing sessions and require a password change at their next sign-in.'}
            </DialogDescription>
          </DialogHeader>
          {temporaryPassword ? (
            <div className="space-y-4">
              <div className="rounded-lg border bg-muted/50 p-4">
                <code className="select-all break-all text-sm">{temporaryPassword}</code>
              </div>
              <Button className="w-full" onClick={() => {
                setPasswordResetUser(null)
                setTemporaryPassword(null)
              }}>
                Done
              </Button>
            </div>
          ) : (
            <div className="space-y-4">
              {passwordResetError && (
                <p role="alert" className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive">
                  {passwordResetError}
                </p>
              )}
              <div className="flex justify-end gap-2">
                <Button
                  variant="outline"
                  disabled={passwordResetBusy}
                  onClick={() => setPasswordResetUser(null)}
                >
                  Cancel
                </Button>
                <Button disabled={passwordResetBusy} onClick={() => void resetUserPassword()}>
                  {passwordResetBusy ? 'Resetting…' : 'Reset password'}
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={passwordDialogOpen} onOpenChange={(open) => {
        setPasswordDialogOpen(open)
        if (!open) setPasswordChangeError(null)
      }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Change your password</DialogTitle>
            <DialogDescription>
              Enter your current password, then choose a new password with at least 8 characters.
            </DialogDescription>
          </DialogHeader>
          <form className="space-y-4" onSubmit={changePassword}>
            <Field label="Current password" name="current_password" type="password" autoComplete="current-password" />
            <Field label="New password" name="password" type="password" minLength={8} autoComplete="new-password" />
            <Field label="Confirm new password" name="password_confirmation" type="password" minLength={8} autoComplete="new-password" />
            {passwordChangeError && (
              <p role="alert" className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive">
                {passwordChangeError}
              </p>
            )}
            <Button className="w-full" disabled={passwordSaving} type="submit">
              {passwordSaving ? 'Saving…' : 'Update password'}
            </Button>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={projectDialogOpen} onOpenChange={(open) => {
        setProjectDialogOpen(open)
        setProjectFormError(null)
        if (open) setNotice(null)
        if (!open) setEditingProject(null)
      }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editingProject ? 'Edit project details' : 'Start a project'}</DialogTitle>
            <DialogDescription>{editingProject ? 'Update your project before it is under review.' : 'Create a project record for an enrolled course.'}</DialogDescription>
          </DialogHeader>
          <form className="space-y-4" onSubmit={createProject}>
            <div className="space-y-2">
              <Label htmlFor="course_id">Course</Label>
              <select id="course_id" name="course_id" required defaultValue={editingProject?.course.id} className="h-9 w-full rounded-md border bg-background px-3 text-sm">
                {courses.map((course) => <option key={course.id} value={course.id}>{course.code} — {course.title}</option>)}
              </select>
            </div>
            <Field label="Project title" name="title" defaultValue={editingProject?.title} />
            <div className="space-y-2">
              <Label htmlFor="description">Description</Label>
              <Textarea id="description" name="description" required maxLength={10000} defaultValue={editingProject?.description} />
            </div>
            <div className="space-y-2">
              <Field
                label="GitHub repository URL (optional)"
                name="github_url"
                type="url"
                placeholder="https://github.com/owner/repository"
                defaultValue={editingProject?.github_url ?? ''}
                onChange={() => setProjectFormError(null)}
              />
              <p className="text-xs text-muted-foreground">
                Use a GitHub repository link or leave this field blank.
              </p>
            </div>
            {projectFormError && (
              <p role="alert" className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive">
                {projectFormError}
              </p>
            )}
            <Button className="w-full" disabled={saving || courses.length === 0} type="submit">
              {saving ? 'Saving…' : editingProject ? 'Save changes' : 'Create project'}
            </Button>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={projectAction !== null} onOpenChange={(open) => {
        if (!open) {
          setProjectAction(null)
          setSelectedProject(null)
        }
      }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {projectAction === 'submit' ? 'Submit project work' : projectAction === 'report' ? 'Update project progress' : 'Review project'}
            </DialogTitle>
            <DialogDescription>{selectedProject?.title}</DialogDescription>
          </DialogHeader>
          <form className="space-y-4" onSubmit={runAction}>
            {projectAction === 'submit' && (
              <>
                <div className="space-y-2">
                  <Label htmlFor="submission_type">Submission type</Label>
                  <select id="submission_type" name="type" className="h-9 w-full rounded-md border bg-background px-3 text-sm">
                    <option value="proposal">Proposal</option>
                    <option value="final">Final project</option>
                    <option value="other">Other</option>
                  </select>
                </div>
                <Field label="Source or repository URL" name="source_url" type="url" placeholder="https://github.com/owner/repository" />
                <div className="space-y-2">
                  <Label htmlFor="document">Project document (PDF, DOC, ZIP, or TXT; up to 10 MB)</Label>
                  <Input id="document" name="document" type="file" accept=".pdf,.doc,.docx,.zip,.txt" />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="submission_notes">Notes</Label>
                  <Textarea id="submission_notes" name="notes" />
                </div>
              </>
            )}
            {projectAction === 'report' && (
              <>
                <Field
                  label="Completion percentage"
                  name="percentage"
                  type="number"
                  min={selectedProject?.completion ?? 0}
                  max={100}
                  defaultValue={selectedProject?.completion ?? 0}
                />
                <p className="-mt-2 text-xs text-muted-foreground">
                  Progress can stay the same or increase from {selectedProject?.completion ?? 0}%, but cannot decrease.
                </p>
                <div className="space-y-2">
                  <Label htmlFor="report_date">Report date</Label>
                  <Input id="report_date" name="report_date" type="date" defaultValue={localDate()} required />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="report_notes">Progress notes</Label>
                  <Textarea id="report_notes" name="notes" required maxLength={5000} />
                </div>
              </>
            )}
            {projectAction === 'review' && (
              <>
                <div className="space-y-2">
                  <Label htmlFor="review_status">Decision</Label>
                  <select
                    id="review_status"
                    value={reviewStatus}
                    onChange={(event) => setReviewStatus(event.target.value as ProjectStatus)}
                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                  >
                    {selectedProject?.status === 'submitted' && <option value="under_review">Move to under review</option>}
                    <option value="approved">Approve</option>
                    <option value="rejected">Request revision</option>
                  </select>
                </div>
                <Field label="Score (optional, 0–100)" name="score" type="number" min={0} max={100} step="0.01" />
                <div className="space-y-2">
                  <Label htmlFor="comments">Feedback</Label>
                  <Textarea id="comments" name="comments" maxLength={10000} />
                </div>
              </>
            )}
            <Button className="w-full" disabled={saving} type="submit">
              {saving ? 'Saving…' : projectAction === 'submit' ? 'Submit work' : projectAction === 'report' ? 'Save progress report' : 'Save review'}
            </Button>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={courseDialogOpen} onOpenChange={(open) => {
        setCourseDialogOpen(open)
        if (!open) setEditingCourse(null)
      }}>
        <DialogContent>
          <DialogHeader><DialogTitle>{editingCourse ? 'Edit course' : 'Add a course'}</DialogTitle><DialogDescription>Set up a course in the tracker.</DialogDescription></DialogHeader>
          <form className="space-y-4" onSubmit={createCourse}>
            <Field label="Course code" name="code" placeholder="CSE-474" defaultValue={editingCourse?.code} />
            <Field label="Course title" name="title" defaultValue={editingCourse?.title} />
            <Field label="Section (optional)" name="section" defaultValue={editingCourse?.section ?? ''} />
            <div className="space-y-2"><Label htmlFor="course_description">Description</Label><Textarea id="course_description" name="description" defaultValue={editingCourse?.description ?? ''} /></div>
            <Button className="w-full" disabled={saving} type="submit">{saving ? 'Saving…' : editingCourse ? 'Save course' : 'Create course'}</Button>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={accountDialogOpen} onOpenChange={setAccountDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Create an account</DialogTitle>
            <DialogDescription>Create a student or supervisor login and share the credentials privately.</DialogDescription>
          </DialogHeader>
          <form className="space-y-4" onSubmit={createAccount}>
            <Field label="Full name" name="name" autoComplete="name" />
            <Field label="Username" name="username" autoComplete="username" />
            <Field label="Email" name="email" type="email" autoComplete="email" />
            <div className="space-y-2">
              <Label htmlFor="account_role">Account role</Label>
              <select
                id="account_role"
                value={newAccountRole}
                onChange={(event) => setNewAccountRole(event.target.value as 'student' | 'supervisor')}
                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
              >
                <option value="student">Student</option>
                <option value="supervisor">Supervisor</option>
              </select>
            </div>
            {newAccountRole === 'student' && (
              <>
                <Field label="Student ID" name="student_id" placeholder="e.g. 20230000001" />
                <Field label="Department" name="department" placeholder="e.g. Computer Science and Engineering" />
                <div className="grid grid-cols-2 gap-3">
                  <Field label="Section" name="section" placeholder="e.g. 03" />
                  <Field label="Intake" name="intake" placeholder="e.g. 45" />
                </div>
              </>
            )}
            <Field label="Temporary password" name="password" type="password" autoComplete="new-password" />
            <Field label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" />
            <Button className="w-full" disabled={saving} type="submit">{saving ? 'Creating…' : 'Create account'}</Button>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={assignmentDialogOpen} onOpenChange={(open) => {
        setAssignmentDialogOpen(open)
        if (!open) setSelectedMemberIds([])
      }}>
        <DialogContent className="w-full min-w-0 sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>Add course members</DialogTitle>
            <DialogDescription>{selectedCourse?.code} · Mark students and supervisors to add them together.</DialogDescription>
          </DialogHeader>
          <form className="min-w-0 space-y-4" onSubmit={assignMembers}>
            <div className="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1fr)_10rem]">
              <div className="min-w-0 space-y-2">
                <Label htmlFor="assignment-member-search">Search members</Label>
                <Input
                  id="assignment-member-search"
                  placeholder="Name, username, or student ID"
                  value={assignmentSearch}
                  onChange={(event) => setAssignmentSearch(event.currentTarget.value)}
                />
              </div>
              <div className="min-w-0 space-y-2">
                <Label htmlFor="assignment-role-filter">Role</Label>
                <select
                  id="assignment-role-filter"
                  value={assignmentRoleFilter}
                  onChange={(event) => {
                    const value = event.currentTarget.value
                    if (value === 'all' || value === 'student' || value === 'supervisor') {
                      setAssignmentRoleFilter(value)
                    }
                  }}
                  className="h-8 w-full rounded-md border bg-background px-2.5 text-sm"
                >
                  <option value="all">All roles</option>
                  <option value="student">Students</option>
                  <option value="supervisor">Supervisors</option>
                </select>
              </div>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="text-sm text-muted-foreground">{selectedMemberIds.length} selected</p>
              <div className="flex flex-wrap justify-end gap-2">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={assignmentCandidates.length === 0}
                  onClick={() => setSelectedMemberIds((current) => Array.from(new Set([
                    ...current,
                    ...assignmentCandidates.map((item) => item.id),
                  ])))}
                >
                  Select visible
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  disabled={selectedMemberIds.length === 0}
                  onClick={() => setSelectedMemberIds([])}
                >
                  Clear
                </Button>
              </div>
            </div>
            <div className="max-h-72 min-w-0 overflow-x-hidden overflow-y-auto rounded-lg border">
              {assignmentCandidates.length > 0 ? (
                <ul className="divide-y">
                  {assignmentCandidates.map((item) => (
                    <li key={item.id}>
                      <label
                        htmlFor={`course-member-${item.id}`}
                        className="flex min-w-0 cursor-pointer items-center gap-3 px-3 py-2.5 hover:bg-muted/50"
                      >
                        <input
                          id={`course-member-${item.id}`}
                          type="checkbox"
                          className="size-4 shrink-0 accent-primary"
                          checked={selectedMemberIds.includes(item.id)}
                          onChange={(event) => {
                            const checked = event.currentTarget.checked
                            setSelectedMemberIds((current) => checked
                              ? current.includes(item.id) ? current : [...current, item.id]
                              : current.filter((id) => id !== item.id))
                          }}
                        />
                        <Avatar className="size-8 shrink-0">
                          <AvatarImage alt="" src={item.avatar_url ?? undefined} />
                          <AvatarFallback>{initials(item.name)}</AvatarFallback>
                        </Avatar>
                        <span className="min-w-0 flex-1 overflow-hidden">
                          <span className="block truncate font-medium">{item.name}</span>
                          <span className="block truncate text-xs text-muted-foreground">
                            @{item.username} · {item.role === 'student'
                              ? studentDetails(item)
                              : [item.designation, item.department].filter(Boolean).join(' · ') || 'Supervisor'}
                          </span>
                        </span>
                        <Badge className="shrink-0" variant="secondary">{item.role}</Badge>
                      </label>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="p-6 text-center text-sm text-muted-foreground">
                  {availableCourseMembers.length === 0
                    ? 'All students and supervisors are already assigned to this course.'
                    : 'No members match the current search and role filter.'}
                </p>
              )}
            </div>
            <Button className="w-full" disabled={saving || selectedMemberIds.length === 0} type="submit">
              {saving ? 'Adding members…' : `Add ${selectedMemberIds.length || ''} member${selectedMemberIds.length === 1 ? '' : 's'}`}
            </Button>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog
        open={studentRosterCourse !== null}
        onOpenChange={(open) => {
          if (!open) {
            setStudentRosterCourse(null)
            setStudentRosterSearch('')
          }
        }}
      >
        <DialogContent className="w-full min-w-0 sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>{studentRosterCourse?.code} students</DialogTitle>
            <DialogDescription>
              Browse and search {studentRosterCourse?.students?.length ?? 0} assigned students.
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-3">
            <Label htmlFor="student-roster-search">Search students</Label>
            <Input
              id="student-roster-search"
              placeholder="Name, student ID, or section"
              value={studentRosterSearch}
              onChange={(event) => setStudentRosterSearch(event.currentTarget.value)}
            />
            <div className="max-h-[60vh] min-w-0 overflow-y-auto rounded-lg border px-3">
              {studentRosterEntries.length > 0 ? (
                <ul className="divide-y">
                  {studentRosterEntries.map((student) => (
                    <li key={student.id}>
                      <StudentRosterItem showDepartment student={student} />
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="py-8 text-center text-sm text-muted-foreground">
                  No students match this search.
                </p>
              )}
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={deadlineDialogOpen} onOpenChange={(open) => {
        setDeadlineDialogOpen(open)
        if (!open) setEditingDeadline(null)
      }}>
        <DialogContent>
          <DialogHeader><DialogTitle>{editingDeadline ? 'Edit deadline' : 'Add a deadline'}</DialogTitle><DialogDescription>Set a course or project due date.</DialogDescription></DialogHeader>
          <form className="space-y-4" onSubmit={createDeadline}>
            <Field label="Deadline title" name="title" defaultValue={editingDeadline?.title} />
            <div className="space-y-2"><Label htmlFor="due_at">Due date and time</Label><Input id="due_at" name="due_at" type="datetime-local" required defaultValue={editingDeadline ? localDateTime(editingDeadline.due_at) : undefined} /></div>
            {!editingDeadline && <div className="space-y-2">
              <Label htmlFor="target_type">Applies to</Label>
              <select
                id="target_type"
                name="target_type"
                value={deadlineTargetType}
                onChange={(event) => setDeadlineTargetType(event.target.value as 'course' | 'project')}
                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
              >
                <option value="course">Course</option>
                <option value="project">Project</option>
              </select>
            </div>}
            {!editingDeadline && <div className="space-y-2">
              <Label htmlFor="target_id">Course or project</Label>
              <select id="target_id" name="target_id" required className="h-9 w-full rounded-md border bg-background px-3 text-sm">
                {deadlineTargetType === 'course'
                  ? courses.map((course) => <option key={course.id} value={course.id}>{course.code} — {course.title}</option>)
                  : projects.map((project) => <option key={project.id} value={project.id}>{project.title}</option>)}
              </select>
            </div>}
            <Button className="w-full" disabled={saving || (!editingDeadline && (deadlineTargetType === 'course' ? courses.length : projects.length) === 0)} type="submit">{saving ? 'Saving…' : editingDeadline ? 'Save deadline' : 'Create deadline'}</Button>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  )
}

function PageHeading({
  eyebrow,
  title,
  description,
  action,
}: {
  eyebrow: string
  title: string
  description: string
  action?: React.ReactNode
}) {
  return (
    <div className="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p className="text-sm text-muted-foreground">{eyebrow}</p>
        <h1 className="mt-1 text-3xl font-semibold tracking-tight">{title}</h1>
        <p className="mt-2 text-sm text-muted-foreground">{description}</p>
      </div>
      {action}
    </div>
  )
}

function EmptyState({ title, description }: { title: string; description: string }) {
  return (
    <Card className="border-dashed">
      <CardContent className="flex min-h-48 flex-col items-center justify-center text-center">
        <ClipboardList className="mb-3 size-8 text-muted-foreground" />
        <p className="font-medium">{title}</p>
        <p className="mt-1 text-sm text-muted-foreground">{description}</p>
      </CardContent>
    </Card>
  )
}

function DeadlineList({
  deadlines,
  expanded = false,
  canManage = false,
  onEdit,
}: {
  deadlines: Deadline[]
  expanded?: boolean
  canManage?: boolean
  onEdit?: (deadline: Deadline) => void
}) {
  if (deadlines.length === 0) {
    return <EmptyState title="Nothing due soon" description="Upcoming deadlines will appear here." />
  }

  return (
    <Card>
      <CardContent className="divide-y p-0">
        {deadlines.map((deadline) => (
          <div key={deadline.id} className="flex items-center gap-3 p-4">
            <div className={`grid size-10 shrink-0 place-items-center rounded-lg ${deadline.overdue ? 'bg-rose-50 text-rose-700' : 'bg-muted text-muted-foreground'}`}>
              <CalendarDays className="size-4" />
            </div>
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-medium">{deadline.title}</p>
              <p className="truncate text-xs text-muted-foreground">
                {deadline.course?.code || deadline.project?.title || 'Project'}
                {expanded && ` · ${deadline.course?.title || 'Project deadline'}`}
              </p>
            </div>
            <div className="text-right">
              <p className="whitespace-nowrap text-sm">{formatDate(deadline.due_at)}</p>
              {deadline.overdue && <Badge variant="destructive" className="mt-1">Overdue</Badge>}
            </div>
            {canManage && onEdit && (
              <Button
                size="sm"
                variant="ghost"
                onClick={() => onEdit(deadline)}
              >
                Edit
              </Button>
            )}
          </div>
        ))}
      </CardContent>
    </Card>
  )
}
