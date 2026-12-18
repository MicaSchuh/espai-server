package app.espai.views;

import app.espai.Constants;
import app.espai.dao.Seasons;
import app.espai.model.Season;
import jakarta.enterprise.context.RequestScoped;
import jakarta.faces.context.ExternalContext;
import jakarta.faces.context.FacesContext;
import jakarta.inject.Inject;
import jakarta.inject.Named;

/**
 *
 * @author rborowski
 */
@Named
@RequestScoped
public class SeasonContext {

  @Inject
  private Seasons seasons;

  public Season getCurrentSeason() {
    ExternalContext econtext = FacesContext.getCurrentInstance().getExternalContext();
    String seasonId = econtext.getRequestParameterMap().get(Constants.SEASON_ID);

    if (seasonId != null && seasonId.matches("\\d+")) {
      return seasons.get(Long.parseLong(seasonId));
    }

    return null;
  }
}
