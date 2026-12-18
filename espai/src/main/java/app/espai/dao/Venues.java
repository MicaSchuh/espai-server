/**
 * This software was created with xprs.
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.dao;

import app.espai.model.Venue;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Named;
import jakarta.persistence.TypedQuery;
import java.util.List;

/**
 * DAO class for venue
 */
@Named
@ApplicationScoped
public class Venues extends AbstractVenues {

  public Venue getBySlug(String slug) {

    TypedQuery<Venue> query = em.createQuery("SELECT v FROM Venue v WHERE v.slug = :slug", Venue.class);
    query.setParameter("slug", slug);

    List<Venue> result = query.getResultList();

    if (result.isEmpty()) {
      return null;
    }

    return result.get(0);
  }

}