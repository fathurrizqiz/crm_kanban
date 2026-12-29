import { createRoot } from 'react-dom/client'
import App from './App'
import './index.css'
import { getTheme, saveTheme } from './theme'

saveTheme(getTheme())
createRoot(document.getElementById('root')!).render(<App />)
